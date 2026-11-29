<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Enums\SpaceCategory;
use App\Models\Booking;
use App\Models\Profile;
use App\Models\Space;
use App\Models\User;
use Database\Seeders\ProfileSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class BookingManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;      // responsável pelo espaço A
    private User $owner2;     // responsável por outro espaço
    private User $volunteer;
    private User $other;      // outro voluntário
    private User $gestor;
    private Space $space;

    protected function setUp(): void
    {
        parent::setUp();

        // Segunda-feira, 09/11/2026, 10:30
        Carbon::setTestNow('2026-11-09 10:30:00');

        $this->seed(ProfileSeeder::class);
        $this->owner = $this->makeUser('owner@test.com', '00000000001', Profile::RESPONSAVEL);
        $this->owner2 = $this->makeUser('owner2@test.com', '00000000002', Profile::RESPONSAVEL);
        $this->volunteer = $this->makeUser('vol@test.com', '00000000003', Profile::VOLUNTARIO);
        $this->other = $this->makeUser('other@test.com', '00000000004', Profile::VOLUNTARIO);
        $this->gestor = $this->makeUser('gestor@test.com', '00000000005', Profile::GESTOR);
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

    private function makeSpace(array $attrs = [], ?User $responsible = null): Space
    {
        return Space::create($attrs + [
            'name' => 'Sala 101', 'category' => SpaceCategory::SalaDeAula, 'capacity' => 30,
            'location' => 'Bloco A', 'responsible_id' => ($responsible ?? $this->owner)->id,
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

    private function patchBooking(Booking $booking, array $payload, ?User $user = null, string $profile = Profile::VOLUNTARIO)
    {
        return $this->patchJson("/api/reservas/{$booking->id}", $payload, $this->tokenFor($user ?? $this->volunteer, $profile));
    }

    private function cancel(Booking $booking, ?User $user = null, string $profile = Profile::VOLUNTARIO)
    {
        return $this->deleteJson("/api/reservas/{$booking->id}", [], $this->tokenFor($user ?? $this->volunteer, $profile));
    }

    /** Cria 3 reservas com created_at crescente: b1 (espaço A) < b2 (espaço B) < b3 (espaço A). */
    private function seedPanel(): array
    {
        $spaceB = $this->makeSpace(['name' => 'Auditório'], $this->owner2);

        $b1 = $this->booking(['date' => '2026-11-10', 'status' => BookingStatus::Pendente]);
        $b2 = $this->booking(['space_id' => $spaceB->id, 'date' => '2026-11-12', 'user_id' => $this->other->id]);
        $b3 = $this->booking(['date' => '2026-11-20', 'start_time' => '14:00', 'end_time' => '16:00', 'user_id' => $this->other->id]);

        Booking::whereKey($b1->id)->update(['created_at' => '2026-11-01 08:00:00']);
        Booking::whereKey($b2->id)->update(['created_at' => '2026-11-02 08:00:00']);
        Booking::whereKey($b3->id)->update(['created_at' => '2026-11-03 08:00:00']);

        return [$b1, $b2, $b3, $spaceB];
    }

    // ---------------------------------------------------------------- PATCH

    public function test_owner_can_reschedule(): void
    {
        $booking = $this->booking();

        $this->patchBooking($booking, ['start_time' => '14:00', 'end_time' => '16:00'])
            ->assertOk()
            ->assertJsonPath('data.start_time', '14:00')
            ->assertJsonPath('data.end_time', '16:00')
            ->assertJsonPath('data.status', 'confirmada');
    }

    public function test_can_move_over_its_own_old_slot(): void
    {
        $booking = $this->booking(); // 10h–12h

        $this->patchBooking($booking, ['start_time' => '11:00', 'end_time' => '13:00'])
            ->assertOk()
            ->assertJsonPath('data.start_time', '11:00');
    }

    public function test_cannot_move_onto_another_booking(): void
    {
        $mine = $this->booking();
        $this->booking(['user_id' => $this->other->id, 'start_time' => '14:00', 'end_time' => '16:00']);

        $this->patchBooking($mine, ['start_time' => '15:00', 'end_time' => '17:00'])
            ->assertStatus(409)
            ->assertJsonPath('conflicts.0.start_time', '14:00');

        $this->assertDatabaseHas('bookings', ['id' => $mine->id, 'start_time' => '10:00']);
    }

    public function test_changing_only_activity_skips_schedule_rules_and_free_text_notes_are_rejected(): void
    {
        // Hoje às 14h: já viola a antecedência mínima, mas existe e ainda não começou
        $booking = $this->booking(['date' => '2026-11-09', 'start_time' => '14:00', 'end_time' => '15:00']);

        $this->patchBooking($booking, ['activity' => 'Novo título', 'attendees' => 10])
            ->assertOk()
            ->assertJsonPath('data.activity', 'Novo título');

        $this->patchBooking($booking, ['notes' => 'clinical information'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('notes');
    }

    public function test_schedule_change_on_approval_space_goes_back_to_pending(): void
    {
        $space = $this->makeSpace(['name' => 'Auditório', 'requires_approval' => true]);
        $booking = $this->booking(['space_id' => $space->id]);

        $this->patchBooking($booking, ['start_time' => '14:00', 'end_time' => '16:00'])
            ->assertOk()
            ->assertJsonPath('data.status', 'pendente');
    }

    public function test_cannot_edit_started_finished_or_cancelled(): void
    {
        $finished = $this->booking(['date' => '2026-11-09', 'start_time' => '08:00', 'end_time' => '09:00']);
        $started = $this->booking(['date' => '2026-11-09', 'start_time' => '10:00', 'end_time' => '11:00']);
        $cancelled = $this->booking(['status' => BookingStatus::Cancelada]);

        foreach ([$finished, $started, $cancelled] as $booking) {
            $this->patchBooking($booking, ['activity' => 'Novo'])
                ->assertStatus(422)
                ->assertJsonValidationErrors('status');
        }
    }

    public function test_end_before_start_when_only_one_time_is_sent(): void
    {
        $booking = $this->booking(); // 10h–12h

        $this->patchBooking($booking, ['end_time' => '09:00'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('end_time');
    }

    public function test_cannot_change_the_space(): void
    {
        $booking = $this->booking();

        $this->patchBooking($booking, ['space_id' => 999])
            ->assertStatus(422)
            ->assertJsonValidationErrors('space_id');
    }

    public function test_only_the_owner_can_edit(): void
    {
        $booking = $this->booking();

        $this->patchBooking($booking, ['activity' => 'X'], $this->other)->assertForbidden();
        $this->patchBooking($booking, ['activity' => 'X'], $this->owner, Profile::RESPONSAVEL)->assertForbidden();
        $this->patchBooking($booking, ['activity' => 'X'], $this->gestor, Profile::GESTOR)->assertForbidden();
        $this->app['auth']->forgetGuards();
        $this->patchJson("/api/reservas/{$booking->id}", ['activity' => 'X'])->assertUnauthorized();
    }

    // --------------------------------------------------------------- DELETE

    public function test_owner_can_cancel(): void
    {
        $booking = $this->booking();

        $this->cancel($booking)
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelada');

        $this->assertDatabaseHas('bookings', ['id' => $booking->id, 'status' => 'cancelada']);
        $this->assertDatabaseCount('bookings', 1); // não apaga a linha
    }

    public function test_cancelling_frees_the_slot(): void
    {
        $booking = $this->booking(); // 10h–12h
        $this->cancel($booking)->assertOk();

        $this->postJson('/api/reservas', [
            'space_id' => $this->space->id, 'date' => '2026-11-10',
            'start_time' => '10:00', 'end_time' => '12:00', 'activity' => 'Outra turma', 'attendees' => 10,
        ], $this->tokenFor($this->other, Profile::VOLUNTARIO))->assertCreated();
    }

    public function test_cannot_cancel_twice_or_after_it_ended(): void
    {
        $booking = $this->booking();
        $this->cancel($booking)->assertOk();
        $this->cancel($booking)->assertStatus(422)->assertJsonValidationErrors('status');

        $finished = $this->booking(['date' => '2026-11-09', 'start_time' => '08:00', 'end_time' => '09:00']);
        $this->cancel($finished)->assertStatus(422)->assertJsonValidationErrors('status');
    }

    public function test_pending_booking_can_be_cancelled(): void
    {
        $booking = $this->booking(['status' => BookingStatus::Pendente]);

        $this->cancel($booking)->assertOk()->assertJsonPath('data.status', 'cancelada');
    }

    public function test_other_volunteer_cannot_cancel(): void
    {
        $this->cancel($this->booking(), $this->other)->assertForbidden();
    }

    public function test_space_manager_can_cancel(): void
    {
        $booking = $this->booking();

        $this->cancel($booking, $this->owner, Profile::RESPONSAVEL)
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelada');
    }

    public function test_manager_of_another_space_cannot_cancel(): void
    {
        $booking = $this->booking();

        $this->cancel($booking, $this->owner2, Profile::RESPONSAVEL)->assertForbidden();
    }

    public function test_gestor_cannot_cancel(): void
    {
        $this->cancel($this->booking(), $this->gestor, Profile::GESTOR)->assertForbidden();
    }

    public function test_cancel_unknown_booking_returns_404(): void
    {
        $this->deleteJson('/api/reservas/9999', [], $this->tokenFor($this->volunteer, Profile::VOLUNTARIO))
            ->assertNotFound();
    }

    // --------------------------------------------------- GET /reservas/recentes

    public function test_recent_gestor_sees_all_newest_first(): void
    {
        [$b1, $b2, $b3] = $this->seedPanel();

        $this->getJson('/api/reservas/recentes', $this->tokenFor($this->gestor, Profile::GESTOR))
            ->assertOk()
            ->assertJsonCount(3, 'data')
            ->assertJsonPath('data.0.id', $b3->id)
            ->assertJsonPath('data.2.id', $b1->id)
            ->assertJsonPath('data.0.user.name', 'other@test.com')
            ->assertJsonPath('data.0.space.name', 'Sala 101');
    }

    public function test_recent_manager_sees_only_own_spaces(): void
    {
        $this->seedPanel();

        $this->getJson('/api/reservas/recentes', $this->tokenFor($this->owner, Profile::RESPONSAVEL))
            ->assertOk()->assertJsonCount(2, 'data');

        $this->getJson('/api/reservas/recentes', $this->tokenFor($this->owner2, Profile::RESPONSAVEL))
            ->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_recent_is_not_available_to_volunteers(): void
    {
        $this->getJson('/api/reservas/recentes', $this->tokenFor($this->volunteer, Profile::VOLUNTARIO))
            ->assertForbidden();
    }

    public function test_recent_requires_authentication(): void
    {
        $this->getJson('/api/reservas/recentes')->assertUnauthorized();
    }

    public function test_recent_filters(): void
    {
        [, , , $spaceB] = $this->seedPanel();
        $headers = $this->tokenFor($this->gestor, Profile::GESTOR);

        $this->getJson('/api/reservas/recentes?status=pendente', $headers)
            ->assertOk()->assertJsonCount(1, 'data');

        $this->getJson('/api/reservas/recentes?from=2026-11-11&to=2026-11-15', $this->tokenFor($this->gestor, Profile::GESTOR))
            ->assertOk()->assertJsonCount(1, 'data');

        $this->getJson('/api/reservas/recentes?from=2026-11-12', $this->tokenFor($this->gestor, Profile::GESTOR))
            ->assertOk()->assertJsonCount(2, 'data');

        $this->getJson("/api/reservas/recentes?space_id={$this->space->id}", $this->tokenFor($this->gestor, Profile::GESTOR))
            ->assertOk()->assertJsonCount(2, 'data');

        $this->getJson("/api/reservas/recentes?space_id={$spaceB->id}", $this->tokenFor($this->gestor, Profile::GESTOR))
            ->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_recent_validates_filters(): void
    {
        $this->getJson('/api/reservas/recentes?from=2026-11-20&to=2026-11-10', $this->tokenFor($this->gestor, Profile::GESTOR))
            ->assertStatus(422)->assertJsonValidationErrors('to');

        $this->getJson('/api/reservas/recentes?status=xyz', $this->tokenFor($this->gestor, Profile::GESTOR))
            ->assertStatus(422)->assertJsonValidationErrors('status');
    }
}