<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Enums\SpaceCategory;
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

class NotificationTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;      // responsável pelo espaço
    private User $volunteer;
    private User $other;
    private Space $space;

    protected function setUp(): void
    {
        parent::setUp();

        // Segunda-feira, 09/11/2026, 10:30
        Carbon::setTestNow('2026-11-09 10:30:00');

        $this->seed(ProfileSeeder::class);
        $this->owner = $this->makeUser('owner@test.com', '00000000001', Profile::RESPONSAVEL);
        $this->volunteer = $this->makeUser('vol@test.com', '00000000002', Profile::VOLUNTARIO);
        $this->other = $this->makeUser('other@test.com', '00000000003', Profile::VOLUNTARIO);
        $this->space = $this->makeSpace();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function makeUser(string $email, string $cpf, string $profile): User
    {
        $user = User::create(['name' => $email, 'email' => $email, 'cpf' => $cpf, 'password' => 'password']);
        $user->profiles()->sync(Profile::where('slug', $profile)->pluck('id'));

        return $user;
    }

    private function tokenFor(User $user, string $profile): array
    {
        $this->app['auth']->forgetGuards();

        return ['Authorization' => 'Bearer '.$user->createToken('t', [$profile])->plainTextToken];
    }

    private function makeSpace(array $attrs = []): Space
    {
        return Space::create($attrs + [
            'name' => 'Sala 101', 'category' => SpaceCategory::SalaDeAula, 'capacity' => 30,
            'location' => 'Bloco A', 'responsible_id' => $this->owner->id,
            'opens_at' => '08:00', 'closes_at' => '18:00',
            'available_days' => [1, 2, 3, 4, 5], 'min_advance_days' => 1,
            'max_duration_hours' => 4, 'requires_approval' => false,
        ]);
    }

    /** Terça-feira, 10/11/2026, 10h–12h, do voluntário, salvo se sobrescrito. */
    private function booking(array $override = []): Booking
    {
        return Booking::create($override + [
            'space_id' => $this->space->id, 'user_id' => $this->volunteer->id,
            'date' => '2026-11-10', 'start_time' => '10:00', 'end_time' => '12:00',
            'activity' => 'Aula', 'attendees' => 10, 'status' => BookingStatus::Confirmada,
        ]);
    }

    private function notice(User $user, string $title, string $at, bool $read = false)
    {
        return $user->notifications()->create([
            'id' => (string) Str::uuid(),
            'type' => BookingNotification::class,
            'data' => ['type' => 'confirmada', 'title' => $title, 'message' => 'm', 'booking_id' => 1, 'space_id' => 1],
            'read_at' => $read ? $at : null,
            'created_at' => $at,
            'updated_at' => $at,
        ]);
    }

    // -------------------------------------------------------------- disparos

    public function test_confirmed_booking_notifies_the_requester(): void
    {
        $this->postJson('/api/reservas', [
            'space_id' => $this->space->id, 'date' => '2026-11-10',
            'start_time' => '10:00', 'end_time' => '12:00', 'activity' => 'Aula', 'attendees' => 10,
        ], $this->tokenFor($this->volunteer, Profile::VOLUNTARIO))->assertCreated();

        $this->assertSame(1, $this->volunteer->notifications()->count());
        $notification = $this->volunteer->notifications()->first();
        $this->assertSame('confirmada', $notification->data['type']);
        $this->assertSame('Reserva confirmada', $notification->data['title']);
        $this->assertSame(0, $this->owner->notifications()->count());
    }

    public function test_pending_booking_notifies_the_requester(): void
    {
        $space = $this->makeSpace(['name' => 'Auditório', 'requires_approval' => true]);

        $this->postJson('/api/reservas', [
            'space_id' => $space->id, 'date' => '2026-11-10',
            'start_time' => '10:00', 'end_time' => '12:00', 'activity' => 'Palestra', 'attendees' => 10,
        ], $this->tokenFor($this->volunteer, Profile::VOLUNTARIO))->assertCreated();

        $this->assertSame('pendente', $this->volunteer->notifications()->first()->data['type']);
    }

        public function test_new_pending_request_notifies_the_space_responsible(): void
    {
        $space = $this->makeSpace(['name' => 'Auditório', 'requires_approval' => true]);

        $this->postJson('/api/reservas', [
            'space_id' => $space->id, 'date' => '2026-11-10',
            'start_time' => '10:00', 'end_time' => '12:00', 'activity' => 'Palestra', 'attendees' => 10,
        ], $this->tokenFor($this->volunteer, Profile::VOLUNTARIO))->assertCreated();

        $this->assertSame(1, $this->volunteer->notifications()->count());

        $this->assertSame(1, $this->owner->notifications()->count());
        $notification = $this->owner->notifications()->first();
        $this->assertSame('solicitacao', $notification->data['type']);
        $this->assertSame('Nova solicitação de reserva', $notification->data['title']);
        $this->assertStringContainsString('vol@test.com', $notification->data['message']);
    }

    public function test_responsible_requesting_in_own_space_is_not_notified_twice(): void
    {
        $space = $this->makeSpace(['name' => 'Auditório', 'requires_approval' => true]);

        $this->postJson('/api/reservas', [
            'space_id' => $space->id, 'date' => '2026-11-10',
            'start_time' => '10:00', 'end_time' => '12:00', 'activity' => 'Reunião', 'attendees' => 10,
        ], $this->tokenFor($this->owner, Profile::RESPONSAVEL))->assertCreated();

        $this->assertSame(1, $this->owner->notifications()->count());
        $this->assertSame('pendente', $this->owner->notifications()->first()->data['type']);
    }

    public function test_responsible_cancelling_notifies_the_requester(): void
    {
        $booking = $this->booking();

        $this->deleteJson("/api/reservas/{$booking->id}", [], $this->tokenFor($this->owner, Profile::RESPONSAVEL))
            ->assertOk();

        $this->assertSame(1, $this->volunteer->notifications()->count());
        $this->assertSame('cancelada', $this->volunteer->notifications()->first()->data['type']);
        $this->assertSame(0, $this->owner->notifications()->count());
    }

    public function test_requester_cancelling_notifies_the_responsible(): void
    {
        $booking = $this->booking();

        $this->deleteJson("/api/reservas/{$booking->id}", [], $this->tokenFor($this->volunteer, Profile::VOLUNTARIO))
            ->assertOk();

        $this->assertSame(1, $this->owner->notifications()->count());
        $notification = $this->owner->notifications()->first();
        $this->assertSame('cancelada', $notification->data['type']);
        $this->assertStringContainsString('vol@test.com', $notification->data['message']);
        $this->assertSame(0, $this->volunteer->notifications()->count());
    }

    public function test_no_notification_when_requester_is_also_the_responsible(): void
    {
        $booking = $this->booking(['user_id' => $this->owner->id]);

        $this->deleteJson("/api/reservas/{$booking->id}", [], $this->tokenFor($this->owner, Profile::RESPONSAVEL))
            ->assertOk();

        $this->assertSame(0, $this->owner->notifications()->count());
    }

    public function test_rescheduling_on_approval_space_notifies_pending(): void
    {
        $space = $this->makeSpace(['name' => 'Auditório', 'requires_approval' => true]);
        $booking = $this->booking(['space_id' => $space->id]);

        $this->patchJson("/api/reservas/{$booking->id}", ['start_time' => '14:00', 'end_time' => '16:00'],
            $this->tokenFor($this->volunteer, Profile::VOLUNTARIO))
            ->assertOk()
            ->assertJsonPath('data.status', 'pendente');

        $this->assertSame(1, $this->volunteer->notifications()->count());
        $this->assertSame('pendente', $this->volunteer->notifications()->first()->data['type']);
    }

    // -------------------------------------------------------------- lembrete

    public function test_reminder_command_sends_once_and_only_when_due(): void
    {
        // Agora são 10:30
        $due = $this->booking(['date' => '2026-11-09', 'start_time' => '11:00', 'end_time' => '12:00']);                         // em 30 min
        $this->booking(['date' => '2026-11-09', 'start_time' => '13:00', 'end_time' => '14:00']);                                 // longe demais
        $this->booking(['date' => '2026-11-09', 'start_time' => '11:10', 'end_time' => '12:00', 'user_id' => $this->other->id, 'status' => BookingStatus::Pendente]);   // pendente
        $this->booking(['date' => '2026-11-09', 'start_time' => '11:20', 'end_time' => '12:00', 'user_id' => $this->other->id, 'status' => BookingStatus::Cancelada]); // cancelada

        $this->artisan('bookings:send-reminders')->assertExitCode(0);

        $this->assertSame(1, $this->volunteer->notifications()->count());
        $notification = $this->volunteer->notifications()->first();
        $this->assertSame('lembrete', $notification->data['type']);
        $this->assertStringContainsString('30 minutos', $notification->data['message']);
        $this->assertSame(0, $this->other->notifications()->count());
        $this->assertNotNull($due->fresh()->reminded_at);

        // Rodando de novo não repete
        $this->artisan('bookings:send-reminders')->assertExitCode(0);
        $this->assertSame(1, $this->volunteer->notifications()->count());
    }

    // ------------------------------------------------------------- endpoints

    public function test_list_notifications_newest_first_with_unread_count_and_filters(): void
    {
        $this->notice($this->volunteer, 'Primeira', '2026-11-09 08:00:00', read: true);
        $this->notice($this->volunteer, 'Segunda', '2026-11-09 09:00:00');
        $this->notice($this->volunteer, 'Terceira', '2026-11-09 10:00:00');
        $this->notice($this->other, 'De outra pessoa', '2026-11-09 10:10:00');

        $this->getJson('/api/notificacoes', $this->tokenFor($this->volunteer, Profile::VOLUNTARIO))
            ->assertOk()
            ->assertJsonCount(3, 'data')
            ->assertJsonPath('data.0.title', 'Terceira')
            ->assertJsonPath('data.2.title', 'Primeira')
            ->assertJsonPath('data.2.read', true)
            ->assertJsonPath('unread_count', 2);

        $this->getJson('/api/notificacoes?status=nao_lidas', $this->tokenFor($this->volunteer, Profile::VOLUNTARIO))
            ->assertOk()->assertJsonCount(2, 'data');

        $this->getJson('/api/notificacoes?status=lidas', $this->tokenFor($this->volunteer, Profile::VOLUNTARIO))
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.title', 'Primeira');
    }

    public function test_notifications_are_private(): void
    {
        $theirs = $this->notice($this->other, 'De outra pessoa', '2026-11-09 10:10:00');

        $this->patchJson("/api/notificacoes/{$theirs->id}/lida", [], $this->tokenFor($this->volunteer, Profile::VOLUNTARIO))
            ->assertNotFound();

        $this->assertNull($theirs->fresh()->read_at);
    }

    public function test_mark_as_read(): void
    {
        $notification = $this->notice($this->volunteer, 'Nova', '2026-11-09 10:00:00');

        $this->patchJson("/api/notificacoes/{$notification->id}/lida", [], $this->tokenFor($this->volunteer, Profile::VOLUNTARIO))
            ->assertOk()
            ->assertJsonPath('data.read', true);

        $this->assertNotNull($notification->fresh()->read_at);
    }

    public function test_mark_all_as_read(): void
    {
        $this->notice($this->volunteer, 'A', '2026-11-09 09:00:00');
        $this->notice($this->volunteer, 'B', '2026-11-09 10:00:00');

        $this->postJson('/api/notificacoes/marcar-todas-lidas', [], $this->tokenFor($this->volunteer, Profile::VOLUNTARIO))
            ->assertOk()
            ->assertJsonPath('unread_count', 0);

        $this->assertSame(0, $this->volunteer->unreadNotifications()->count());
    }

    public function test_notifications_require_authentication(): void
    {
        $this->app['auth']->forgetGuards();

        $this->getJson('/api/notificacoes')->assertUnauthorized();
    }

    public function test_invalid_status_filter(): void
    {
        $this->getJson('/api/notificacoes?status=xyz', $this->tokenFor($this->volunteer, Profile::VOLUNTARIO))
            ->assertStatus(422)->assertJsonValidationErrors('status');
    }
}