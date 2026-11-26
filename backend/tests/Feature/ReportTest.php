<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Enums\SpaceCategory;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\Profile;
use App\Models\Space;
use App\Models\User;
use Database\Seeders\ProfileSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class ReportTest extends TestCase
{
    use RefreshDatabase;

    private User $gestor;
    private User $owner;
    private User $owner2;
    private User $volunteer;
    private Space $spaceA;
    private Space $spaceB;

    protected function setUp(): void
    {
        parent::setUp();

        // Segunda-feira, 09/11/2026, 10:30
        Carbon::setTestNow('2026-11-09 10:30:00');

        $this->seed(ProfileSeeder::class);
        $this->gestor = $this->makeUser('gestor@test.com', '00000000001', 'Gestor Teste', Profile::GESTOR);
        $this->owner = $this->makeUser('owner@test.com', '00000000002', 'Responsável A', Profile::RESPONSAVEL);
        $this->owner2 = $this->makeUser('owner2@test.com', '00000000003', 'Responsável B', Profile::RESPONSAVEL);
        $this->volunteer = $this->makeUser('maria@test.com', '00000000004', 'Maria Silva', Profile::VOLUNTARIO);

        // Os dois funcionam de segunda a sexta, das 08h às 18h (50 h por semana)
        $this->spaceA = $this->makeSpace('Sala 101', SpaceCategory::SalaDeAula, $this->owner);
        $this->spaceB = $this->makeSpace('Auditório', SpaceCategory::Auditorio, $this->owner2);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function makeUser(string $email, string $cpf, string $name, string $profile): User
    {
        $user = User::create(['name' => $name, 'email' => $email, 'cpf' => $cpf, 'password' => 'password']);
        $user->profiles()->sync(Profile::where('slug', $profile)->pluck('id'));

        return $user;
    }

    private function tokenFor(User $user, string $profile): array
    {
        $this->app['auth']->forgetGuards();

        return ['Authorization' => 'Bearer '.$user->createToken('t', [$profile])->plainTextToken];
    }

    private function makeSpace(string $name, SpaceCategory $category, User $responsible): Space
    {
        return Space::create([
            'name' => $name, 'category' => $category, 'capacity' => 30,
            'location' => 'Bloco A', 'responsible_id' => $responsible->id,
            'opens_at' => '08:00', 'closes_at' => '18:00',
            'available_days' => [1, 2, 3, 4, 5], 'min_advance_days' => 1,
            'max_duration_hours' => 4, 'requires_approval' => false,
        ]);
    }

    private function booking(Space $space, string $date, string $start, string $end, BookingStatus $status, array $extra = []): Booking
    {
        return Booking::create($extra + [
            'space_id' => $space->id, 'user_id' => $this->volunteer->id, 'date' => $date,
            'start_time' => $start, 'end_time' => $end, 'activity' => 'Aula', 'attendees' => 10, 'status' => $status,
        ]);
    }

    private function seedBookings(): void
    {
        $this->booking($this->spaceA, '2026-11-10', '10:00', '12:00', BookingStatus::Confirmada);
        $this->booking($this->spaceA, '2026-11-11', '14:00', '16:00', BookingStatus::Pendente);
        $this->booking($this->spaceA, '2026-11-12', '14:00', '16:00', BookingStatus::Cancelada);
        $this->booking($this->spaceB, '2026-11-10', '09:00', '10:00', BookingStatus::Confirmada);
    }

    private function getAs(string $uri, User $user, string $profile)
    {
        return $this->json('GET', $uri, [], $this->tokenFor($user, $profile));
    }

    /** Lê o CSV (sem o BOM) como uma lista de linhas, cada uma uma lista de células. */
    private function parseCsv(string $content): array
    {
        $content = preg_replace('/^\xEF\xBB\xBF/', '', $content);

        return array_map(
            fn ($line) => str_getcsv($line, ';', '"', '\\'),
            preg_split('/\r\n|\n/', trim($content))
        );
    }

    public function test_bookings_preview_has_summary_columns_and_rows(): void
    {
        $this->seedBookings();

        $response = $this->getAs('/api/relatorios/reservas?from=2026-11-01&to=2026-11-30', $this->gestor, Profile::GESTOR)
            ->assertOk()
            ->assertJsonPath('data.type', 'reservas')
            ->assertJsonPath('data.title', 'Relatório de reservas')
            ->assertJsonPath('data.period.from', '2026-11-01')
            ->assertJsonCount(12, 'data.columns')
            ->assertJsonCount(4, 'data.rows')
            ->assertJsonPath('meta.total', 4)
            ->assertJsonPath('data.rows.0.space', 'Auditório')      // ordena por data e horário
            ->assertJsonPath('data.rows.1.space', 'Sala 101')
            ->assertJsonPath('data.rows.1.requester', 'Maria Silva')
            ->assertJsonPath('data.rows.1.status', 'Confirmada');

        $summary = $response->json('data.summary');
        $this->assertEquals(4, $summary['total']);
        $this->assertEquals(2, $summary['by_status']['confirmada']);
        $this->assertEquals(1, $summary['by_status']['pendente']);
        $this->assertEquals(1, $summary['by_status']['cancelada']);
        $this->assertEquals(0, $summary['by_status']['recusada']);
        $this->assertEquals(5, $summary['booked_hours']);           // 2 + 2 + 1 (a cancelada não conta)

        // Minimização de dados: nada de CPF nem e-mail no relatório
        $this->assertStringNotContainsString('00000000004', $response->getContent());
        $this->assertStringNotContainsString('maria@test.com', $response->getContent());
    }

    public function test_bookings_preview_filters_and_pagination(): void
    {
        $this->seedBookings();

        $this->getAs('/api/relatorios/reservas?from=2026-11-01&to=2026-11-30&status=pendente', $this->gestor, Profile::GESTOR)
            ->assertOk()
            ->assertJsonPath('data.summary.total', 1)
            ->assertJsonCount(1, 'data.rows');

        $this->getAs("/api/relatorios/reservas?from=2026-11-01&to=2026-11-30&space_id={$this->spaceA->id}", $this->gestor, Profile::GESTOR)
            ->assertOk()
            ->assertJsonPath('data.summary.total', 3);

        $this->getAs('/api/relatorios/reservas?from=2026-11-11&to=2026-11-30', $this->gestor, Profile::GESTOR)
            ->assertOk()
            ->assertJsonPath('data.summary.total', 2);

        // Segunda página: 2 linhas, mas o resumo continua valendo para as 4 reservas
        $this->getAs('/api/relatorios/reservas?from=2026-11-01&to=2026-11-30&per_page=2&page=2', $this->gestor, Profile::GESTOR)
            ->assertOk()
            ->assertJsonCount(2, 'data.rows')
            ->assertJsonPath('meta.current_page', 2)
            ->assertJsonPath('meta.total', 4)
            ->assertJsonPath('data.summary.total', 4);
    }

    public function test_manager_only_sees_reports_of_their_own_spaces(): void
    {
        $this->seedBookings();

        $this->getAs('/api/relatorios/reservas?from=2026-11-01&to=2026-11-30', $this->owner, Profile::RESPONSAVEL)
            ->assertOk()->assertJsonPath('data.summary.total', 3);

        $this->getAs('/api/relatorios/reservas?from=2026-11-01&to=2026-11-30', $this->owner2, Profile::RESPONSAVEL)
            ->assertOk()->assertJsonPath('data.summary.total', 1);

        $this->getAs('/api/relatorios/ocupacao?from=2026-11-09&to=2026-11-15', $this->owner2, Profile::RESPONSAVEL)
            ->assertOk()->assertJsonCount(1, 'data.rows')->assertJsonPath('data.rows.0.space', 'Auditório');
    }

    public function test_occupancy_preview(): void
    {
        $this->seedBookings();

        $response = $this->getAs('/api/relatorios/ocupacao?from=2026-11-09&to=2026-11-15', $this->gestor, Profile::GESTOR)
            ->assertOk()
            ->assertJsonPath('data.type', 'ocupacao')
            ->assertJsonCount(6, 'data.columns')
            ->assertJsonCount(2, 'data.rows')
            ->assertJsonPath('data.rows.0.space', 'Sala 101')        // maior ocupação primeiro
            ->assertJsonPath('data.rows.0.category', 'Sala de aula')
            ->assertJsonPath('data.rows.1.space', 'Auditório');

        $a = $response->json('data.rows.0');
        $this->assertEquals(2, $a['bookings']);
        $this->assertEquals(4, $a['booked_hours']);        // 2h confirmada + 2h pendente
        $this->assertEquals(50, $a['available_hours']);    // 5 dias x 10 h
        $this->assertEquals(8.0, $a['occupancy_rate']);

        $b = $response->json('data.rows.1');
        $this->assertEquals(1, $b['booked_hours']);
        $this->assertEquals(2.0, $b['occupancy_rate']);

        $summary = $response->json('data.summary');
        $this->assertEquals(2, $summary['spaces']);
        $this->assertEquals(5, $summary['booked_hours']);
        $this->assertEquals(100, $summary['available_hours']);
        $this->assertEquals(5.0, $summary['occupancy_rate']);
    }

    public function test_bookings_csv_is_safe_formatted_and_audited(): void
    {
        $this->booking($this->spaceA, '2026-11-10', '09:00', '10:30', BookingStatus::Confirmada, [
            'activity' => '=HYPERLINK("http://malicioso.test")', 'attendees' => 10,
            'notes' => 'meu telefone 81 99999-0000',
        ]);
        $this->booking($this->spaceA, '2026-11-11', '14:00', '16:00', BookingStatus::Pendente, ['activity' => 'Aula normal']);

        $response = $this->getAs('/api/relatorios/reservas/exportar?from=2026-11-01&to=2026-11-30', $this->gestor, Profile::GESTOR)
            ->assertOk();

        $this->assertStringContainsString('text/csv', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('attachment', $response->headers->get('Content-Disposition'));
        $this->assertStringContainsString('relatorio-reservas-2026-11-01_a_2026-11-30.csv', $response->headers->get('Content-Disposition'));

        $csv = $response->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);            // BOM para o Excel

        $rows = $this->parseCsv($csv);
        $this->assertCount(3, $rows);                                  // cabeçalho + 2 reservas
        $this->assertSame(
            ['ID', 'Espaço', 'Categoria', 'Data', 'Início', 'Término', 'Duração (h)', 'Atividade', 'Participantes', 'Solicitante', 'Status', 'Criada em'],
            $rows[0]
        );

        $this->assertSame('Sala 101', $rows[1][1]);
        $this->assertSame('2026-11-10', $rows[1][3]);
        $this->assertSame('1,5', $rows[1][6]);                         // vírgula decimal
        $this->assertSame('\'=HYPERLINK("http://malicioso.test")', $rows[1][7]);   // CSV injection neutralizado
        $this->assertSame('10', $rows[1][8]);                          // participantes
        $this->assertSame('Maria Silva', $rows[1][9]);
        $this->assertSame('Confirmada', $rows[1][10]);
        $this->assertSame('2', $rows[2][6]);

        // Minimização de dados
        $this->assertStringNotContainsString('99999-0000', $csv);
        $this->assertStringNotContainsString('maria@test.com', $csv);
        $this->assertStringNotContainsString('00000000004', $csv);

        // Auditoria
        $log = AuditLog::where('action', 'report.export')->first();
        $this->assertNotNull($log);
        $this->assertSame($this->gestor->id, $log->user_id);
        $this->assertSame('gestor', $log->profile);
        $this->assertSame('reservas', $log->details['type']);
        $this->assertSame(1, AuditLog::where('action', 'report.export')->count());
    }

    public function test_occupancy_csv(): void
    {
        $this->seedBookings();

        $csv = $this->getAs('/api/relatorios/ocupacao/exportar?from=2026-11-09&to=2026-11-15', $this->gestor, Profile::GESTOR)
            ->assertOk()
            ->streamedContent();

        $rows = $this->parseCsv($csv);

        $this->assertSame(
            ['Espaço', 'Categoria', 'Reservas', 'Horas reservadas', 'Horas disponíveis', 'Taxa de ocupação (%)'],
            $rows[0]
        );
        $this->assertSame(['Sala 101', 'Sala de aula', '2', '4', '50', '8'], $rows[1]);
        $this->assertSame(['Auditório', 'Auditório', '1', '1', '50', '2'], $rows[2]);
    }

    public function test_invalid_requests(): void
    {
        $this->getAs('/api/relatorios/xyz', $this->gestor, Profile::GESTOR)->assertNotFound();

        $this->getAs('/api/relatorios/reservas?from=2026-11-20&to=2026-11-10', $this->gestor, Profile::GESTOR)
            ->assertStatus(422)->assertJsonValidationErrors('to');

        $this->getAs('/api/relatorios/reservas?status=xyz', $this->gestor, Profile::GESTOR)
            ->assertStatus(422)->assertJsonValidationErrors('status');

        $this->getAs('/api/relatorios/reservas?from=2024-01-01&to=2026-11-10', $this->gestor, Profile::GESTOR)
            ->assertStatus(422)->assertJsonValidationErrors('to');
    }
}