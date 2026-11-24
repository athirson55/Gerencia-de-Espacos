<?php

namespace Tests\Feature;

use App\Models\Amenity;
use App\Models\Profile;
use App\Models\Space;
use App\Models\User;
use Database\Seeders\AmenitySeeder;
use Database\Seeders\ProfileSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class FullFlowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Segunda-feira, 09/11/2026, 10:30
        Carbon::setTestNow('2026-11-09 10:30:00');

        $this->seed([ProfileSeeder::class, AmenitySeeder::class]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function makeUser(string $email, string $cpf, array $profiles): User
    {
        $user = User::create(['name' => $email, 'email' => $email, 'cpf' => $cpf, 'password' => 'password']);
        $user->profiles()->sync(Profile::whereIn('slug', $profiles)->pluck('id'));

        return $user;
    }

    private function api(string $method, string $uri, array $data = [], ?string $token = null)
    {
        $this->app['auth']->forgetGuards();

        return $this->json($method, $uri, $data, $token ? ['Authorization' => "Bearer {$token}"] : []);
    }

    /** Login de verdade pela API (e-mail ou CPF). Se houver vários perfis, escolhe o indicado. */
    private function loginAs(string $login, string $profile): string
    {
        $response = $this->api('POST', '/api/auth/login', ['login' => $login, 'password' => 'password'])->assertOk();

        if ($response->json('requires_profile_selection')) {
            return $this->api('POST', '/api/auth/select-profile', ['profile' => $profile], $response->json('token'))
                ->assertOk()
                ->json('token');
        }

        return $response->json('token');
    }

    public function test_complete_reservation_journey(): void
    {
        $this->makeUser('gestor@sesfa.test', '11111111111', [Profile::GESTOR, Profile::RESPONSAVEL, Profile::VOLUNTARIO]);
        $owner = $this->makeUser('owner@sesfa.test', '22222222222', [Profile::RESPONSAVEL, Profile::VOLUNTARIO]);
        $this->makeUser('maria@sesfa.test', '33333333333', [Profile::VOLUNTARIO]);
        $this->makeUser('joao@sesfa.test', '44444444444', [Profile::VOLUNTARIO]);

        // 1. Login: vários perfis exigem a escolha do perfil; um perfil só entra direto; também aceita CPF
        $gestor = $this->loginAs('gestor@sesfa.test', Profile::GESTOR);
        $ownerToken = $this->loginAs('222.222.222-22', Profile::RESPONSAVEL);
        $maria = $this->loginAs('maria@sesfa.test', Profile::VOLUNTARIO);
        $joao = $this->loginAs('joao@sesfa.test', Profile::VOLUNTARIO);

        $this->api('GET', '/api/auth/me', [], $gestor)->assertOk()->assertJsonPath('active_profile.slug', 'gestor');

        // 2. O gestor cadastra o espaço; o voluntário não pode
        $payload = [
            'name' => 'Laboratório 2', 'category' => 'laboratorio', 'capacity' => 25, 'location' => 'Bloco C',
            'responsible_id' => $owner->id, 'opens_at' => '08:00', 'closes_at' => '18:00',
            'available_days' => [1, 2, 3], 'min_advance_days' => 1, 'max_duration_hours' => 4,
            'requires_approval' => false,
            'amenities' => Amenity::whereIn('name', ['Projetor', 'Wi-Fi'])->pluck('id')->all(),
            'rules' => ['Manter o ambiente limpo'],
        ];

        $this->api('POST', '/api/espacos', $payload, $maria)->assertForbidden();
        $this->api('POST', '/api/espacos', $payload, $gestor)->assertCreated();

        $spaceId = Space::where('name', 'Laboratório 2')->value('id');

        // 3. O voluntário encontra o espaço e consulta a disponibilidade (terça, 10/11)
        $this->api('GET', '/api/espacos', [], $maria)->assertOk()->assertJsonFragment(['name' => 'Laboratório 2']);
        $this->api('GET', "/api/espacos/{$spaceId}", [], $maria)->assertOk()->assertJsonFragment(['capacity' => 25]);

        $availability = "/api/espacos/{$spaceId}/disponibilidade?data=2026-11-10";
        $before = $this->api('GET', $availability, [], $maria)->assertOk();
        $this->assertStringNotContainsString('10:00', $before->getContent());

        // 4. Reserva: confirmada na hora (o espaço não exige aprovação)
        $booking = $this->api('POST', '/api/reservas', [
            'space_id' => $spaceId, 'date' => '2026-11-10', 'start_time' => '10:00', 'end_time' => '12:00',
            'activity' => 'Reunião de estudos', 'attendees' => 10,
        ], $maria)->assertCreated()->assertJsonPath('data.status', 'confirmada');
        $bookingId = $booking->json('data.id');

        // 5. A disponibilidade passa a mostrar o horário ocupado; outra pessoa não consegue o mesmo horário
        $after = $this->api('GET', $availability, [], $joao)->assertOk();
        $this->assertStringContainsString('10:00', $after->getContent());

        $this->api('POST', '/api/reservas', [
            'space_id' => $spaceId, 'date' => '2026-11-10', 'start_time' => '11:00', 'end_time' => '13:00',
            'activity' => 'Outro grupo', 'attendees' => 10,
        ], $joao)->assertStatus(409);

        // 6. Notificação para quem reservou; "Minhas reservas" mostra a reserva
        $this->api('GET', '/api/notificacoes', [], $maria)->assertOk()
            ->assertJsonPath('unread_count', 1)
            ->assertJsonPath('data.0.type', 'confirmada');
        $this->api('GET', '/api/minhas-reservas?status=ativas', [], $maria)->assertOk()->assertJsonCount(1, 'data');

        // 7. O responsável e o gestor enxergam a reserva nos painéis
        $this->api('GET', '/api/reservas/recentes', [], $ownerToken)->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.user.name', 'maria@sesfa.test');

        $period = 'from=2026-11-09&to=2026-11-15';
        $this->assertEquals(1, $this->api('GET', "/api/dashboard/metricas?{$period}", [], $gestor)->assertOk()->json('data.total_bookings.value'));
        $this->assertEquals(1, $this->api('GET', "/api/relatorios/reservas?{$period}", [], $gestor)->assertOk()->json('data.summary.total'));

        $csv = $this->api('GET', "/api/relatorios/reservas/exportar?{$period}", [], $gestor)->assertOk()->streamedContent();
        $this->assertStringContainsString('Laboratório 2', $csv);
        $this->assertStringContainsString('Reunião de estudos', $csv);

        // 8. O gestor só observa: não reserva
        $this->api('POST', '/api/reservas', [], $gestor)->assertForbidden();

        // 9. O voluntário cancela: o responsável é avisado e o horário volta a ficar livre
        $this->api('DELETE', "/api/reservas/{$bookingId}", [], $maria)->assertOk()->assertJsonPath('data.status', 'cancelada');

        $this->api('GET', '/api/notificacoes', [], $ownerToken)->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.type', 'cancelada');

        $this->assertEquals(0, $this->api('GET', "/api/dashboard/metricas?{$period}", [], $gestor)->json('data.total_bookings.value'));

        $this->api('POST', '/api/reservas', [
            'space_id' => $spaceId, 'date' => '2026-11-10', 'start_time' => '10:00', 'end_time' => '12:00',
            'activity' => 'Outro grupo', 'attendees' => 10,
        ], $joao)->assertCreated();

        // 10. Logout: o token deixa de valer
        $this->api('POST', '/api/auth/logout', [], $maria)->assertOk();
        $this->api('GET', '/api/auth/me', [], $maria)->assertUnauthorized();
    }
}