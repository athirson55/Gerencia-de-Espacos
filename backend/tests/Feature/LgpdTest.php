<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Enums\SpaceCategory;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\Profile;
use App\Models\Space;
use App\Models\User;
use App\Notifications\BookingNotification;
use Database\Seeders\ProfileSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Tests\TestCase;

class LgpdTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;
    private User $volunteer;
    private User $other;
    private Space $space;

    protected function setUp(): void
    {
        parent::setUp();

        // Segunda-feira, 09/11/2026, 10:30
        Carbon::setTestNow('2026-11-09 10:30:00');

        $this->seed(ProfileSeeder::class);
        $this->owner = $this->makeUser('owner@test.com', '11111111111', Profile::RESPONSAVEL);
        $this->volunteer = $this->makeUser('vol@test.com', '33333333333', Profile::VOLUNTARIO);
        $this->other = $this->makeUser('other@test.com', '44444444444', Profile::VOLUNTARIO);

        $this->space = Space::create([
            'name' => 'Sala 101', 'category' => SpaceCategory::SalaDeAula, 'capacity' => 30,
            'location' => 'Bloco A', 'responsible_id' => $this->owner->id,
            'opens_at' => '08:00', 'closes_at' => '18:00',
            'available_days' => [1, 2, 3, 4, 5], 'min_advance_days' => 1,
            'max_duration_hours' => 4, 'requires_approval' => false,
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function makeUser(string $email, string $cpf, string $profile): User
    {
        $user = User::create([
            'name' => $email, 'email' => $email, 'cpf' => $cpf, 'phone' => '81999990000', 'password' => 'password',
        ]);
        $user->profiles()->sync(Profile::where('slug', $profile)->pluck('id'));

        return $user;
    }

    private function tokenFor(User $user, string $profile): array
    {
        $this->app['auth']->forgetGuards();

        return ['Authorization' => 'Bearer '.$user->createToken('t', [$profile])->plainTextToken];
    }

    private function booking(User $user, string $date, ?string $notes, BookingStatus $status = BookingStatus::Confirmada): Booking
    {
        return Booking::create([
            'space_id' => $this->space->id, 'user_id' => $user->id, 'date' => $date,
            'start_time' => '10:00', 'end_time' => '12:00', 'activity' => 'Aula', 'attendees' => 10,
            'notes' => $notes, 'status' => $status,
        ]);
    }

    private function notice(User $user, string $title): void
    {
        $user->notifications()->create([
            'id' => (string) Str::uuid(),
            'type' => BookingNotification::class,
            'data' => ['type' => 'confirmada', 'title' => $title, 'message' => 'm', 'booking_id' => 1, 'space_id' => 1],
            'read_at' => null,
        ]);
    }

    public function test_user_can_export_all_of_their_own_data(): void
    {
        $this->booking($this->volunteer, '2026-11-02', 'Preciso de projetor');
        $this->booking($this->volunteer, '2026-11-16', null);
        $this->booking($this->other, '2026-11-17', 'Segredo de outra pessoa');
        $this->notice($this->volunteer, 'Minha notificação');
        $this->notice($this->other, 'Notificação alheia');

        $response = $this->getJson('/api/lgpd/meus-dados', $this->tokenFor($this->volunteer, Profile::VOLUNTARIO))->assertOk();
        $data = $response->json('data');

        $this->assertSame('33333333333', $data['user']['cpf']);
        $this->assertSame('vol@test.com', $data['user']['email']);
        $this->assertSame(['voluntario'], $data['profiles']);
        $this->assertCount(2, $data['bookings']);
        $this->assertSame('Preciso de projetor', $data['bookings'][0]['notes']);
        $this->assertCount(1, $data['notifications']);
        $this->assertStringNotContainsString('other@test.com', $response->getContent());
        $this->assertStringNotContainsString('Segredo de outra pessoa', $response->getContent());

        $this->assertSame(1, AuditLog::where('action', 'lgpd.export')->where('user_id', $this->volunteer->id)->count());
    }

    public function test_anonymize_requires_the_correct_password(): void
    {
        $this->postJson('/api/lgpd/anonimizar', ['password' => 'errada'], $this->tokenFor($this->volunteer, Profile::VOLUNTARIO))
            ->assertStatus(422)
            ->assertJsonValidationErrors('password');

        $this->assertTrue($this->volunteer->fresh()->is_active);
        $this->assertSame('33333333333', $this->volunteer->fresh()->cpf);
    }

    public function test_cannot_anonymize_with_active_bookings(): void
    {
        $this->booking($this->volunteer, '2026-11-16', null);

        $this->postJson('/api/lgpd/anonimizar', ['password' => 'password'], $this->tokenFor($this->volunteer, Profile::VOLUNTARIO))
            ->assertStatus(422)
            ->assertJsonValidationErrors('account');

        $this->assertTrue($this->volunteer->fresh()->is_active);
    }

    public function test_cannot_anonymize_while_responsible_for_a_space(): void
    {
        $this->postJson('/api/lgpd/anonimizar', ['password' => 'password'], $this->tokenFor($this->owner, Profile::RESPONSAVEL))
            ->assertStatus(422)
            ->assertJsonValidationErrors('account');

        $this->assertTrue($this->owner->fresh()->is_active);
    }

    public function test_anonymize_removes_personal_data_but_keeps_the_history(): void
    {
        $this->booking($this->other, '2026-11-02', 'Meu telefone é 81 99999-0000'); // já passou
        $this->notice($this->other, 'Aviso');
        $headers = $this->tokenFor($this->other, Profile::VOLUNTARIO);

        $this->postJson('/api/lgpd/anonimizar', ['password' => 'password'], $headers)->assertOk();

        $fresh = $this->other->fresh();
        $this->assertSame('Usuário anonimizado', $fresh->name);
        $this->assertSame("anonimo-{$fresh->id}@anonimizado.invalid", $fresh->email);
        $this->assertNull($fresh->cpf);
        $this->assertNull($fresh->phone);
        $this->assertFalse($fresh->is_active);
        $this->assertSame(0, $fresh->profiles()->count());
        $this->assertSame(0, $fresh->tokens()->count());
        $this->assertSame(0, $fresh->notifications()->count());

        // A reserva continua no histórico, sem as observações
        $booking = Booking::where('user_id', $fresh->id)->first();
        $this->assertNotNull($booking);
        $this->assertNull($booking->notes);

        $this->assertTrue(AuditLog::where('action', 'lgpd.anonymize')->where('user_id', $fresh->id)->exists());

        // O token antigo e o login antigo deixam de funcionar
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/auth/me', $headers)->assertUnauthorized();
        $this->postJson('/api/auth/login', ['login' => 'other@test.com', 'password' => 'password'])->assertStatus(401);
    }
}