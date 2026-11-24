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

class BookingReviewTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;      // responsável pelo espaço
    private User $owner2;     // responsável por outro espaço
    private User $volunteer;
    private User $other;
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

        $this->space = Space::create([
            'name' => 'Auditório', 'category' => SpaceCategory::Auditorio, 'capacity' => 200,
            'location' => 'Bloco B', 'responsible_id' => $this->owner->id,
            'opens_at' => '08:00', 'closes_at' => '18:00',
            'available_days' => [1, 2, 3, 4, 5], 'min_advance_days' => 1,
            'max_duration_hours' => 4, 'requires_approval' => true,
        ]);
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

    /** Terça-feira, 10/11/2026, 10h–12h, do voluntário, pendente, salvo se sobrescrito. */
    private function pending(array $override = []): Booking
    {
        return Booking::create($override + [
            'space_id' => $this->space->id, 'user_id' => $this->volunteer->id,
            'date' => '2026-11-10', 'start_time' => '10:00', 'end_time' => '12:00',
            'activity' => 'Palestra', 'attendees' => 10, 'status' => BookingStatus::Pendente,
        ]);
    }

    private function reviewAs(string $action, Booking $booking, ?User $user = null, string $profile = Profile::RESPONSAVEL)
    {
        return $this->patchJson("/api/reservas/{$booking->id}/{$action}", [], $this->tokenFor($user ?? $this->owner, $profile));
    }

    public function test_responsible_approves_a_pending_request(): void
    {
        $booking = $this->pending();

        $this->getJson('/api/reservas/recentes?status=pendente', $this->tokenFor($this->owner, Profile::RESPONSAVEL))
            ->assertOk()->assertJsonCount(1, 'data');

        $this->reviewAs('aprovar', $booking)
            ->assertOk()
            ->assertJsonPath('data.status', 'confirmada')
            ->assertJsonPath('data.user.name', 'vol@test.com');

        $fresh = $booking->fresh();
        $this->assertSame(BookingStatus::Confirmada, $fresh->status);
        $this->assertSame($this->owner->id, $fresh->reviewed_by);
        $this->assertNotNull($fresh->reviewed_at);

        $notification = $this->volunteer->notifications()->first();
        $this->assertSame('confirmada', $notification->data['type']);
        $this->assertStringContainsString('aprovada', $notification->data['message']);

        $this->getJson('/api/reservas/recentes?status=pendente', $this->tokenFor($this->owner, Profile::RESPONSAVEL))
            ->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_responsible_refuses_and_the_slot_is_released(): void
    {
        $booking = $this->pending();

        $this->reviewAs('recusar', $booking)
            ->assertOk()
            ->assertJsonPath('data.status', 'recusada');

        $fresh = $booking->fresh();
        $this->assertSame(BookingStatus::Recusada, $fresh->status);
        $this->assertSame($this->owner->id, $fresh->reviewed_by);
        $this->assertNotNull($fresh->reviewed_at);

        $notification = $this->volunteer->notifications()->first();
        $this->assertSame('recusada', $notification->data['type']);
        $this->assertSame('Solicitação recusada', $notification->data['title']);

        // A recusada vai para o histórico de quem pediu
        $this->getJson('/api/minhas-reservas?status=historico', $this->tokenFor($this->volunteer, Profile::VOLUNTARIO))
            ->assertOk()->assertJsonCount(1, 'data');

        // O horário voltou a ficar livre para outra pessoa
        $this->postJson('/api/reservas', [
            'space_id' => $this->space->id, 'date' => '2026-11-10',
            'start_time' => '10:00', 'end_time' => '12:00', 'activity' => 'Outro grupo', 'attendees' => 10,
        ], $this->tokenFor($this->other, Profile::VOLUNTARIO))->assertCreated();
    }

    public function test_a_request_can_only_be_reviewed_once(): void
    {
        $booking = $this->pending();

        $this->reviewAs('aprovar', $booking)->assertOk();

        $this->reviewAs('aprovar', $booking)->assertStatus(422)->assertJsonValidationErrors('status');
        $this->reviewAs('recusar', $booking)->assertStatus(422)->assertJsonValidationErrors('status');

        $this->assertSame(BookingStatus::Confirmada, $booking->fresh()->status);
    }

    public function test_only_pending_requests_can_be_reviewed(): void
    {
        $confirmed = $this->pending(['status' => BookingStatus::Confirmada, 'start_time' => '08:00', 'end_time' => '09:00']);
        $cancelled = $this->pending(['status' => BookingStatus::Cancelada, 'start_time' => '13:00', 'end_time' => '14:00']);

        foreach ([$confirmed, $cancelled] as $booking) {
            $this->reviewAs('aprovar', $booking)->assertStatus(422)->assertJsonValidationErrors('status');
            $this->reviewAs('recusar', $booking)->assertStatus(422)->assertJsonValidationErrors('status');
        }
    }

    public function test_cannot_approve_after_the_start_but_can_refuse(): void
    {
        // Hoje, 09h–10h, e agora são 10:30
        $booking = $this->pending(['date' => '2026-11-09', 'start_time' => '09:00', 'end_time' => '10:00']);

        $this->reviewAs('aprovar', $booking)->assertStatus(422)->assertJsonValidationErrors('status');
        $this->assertSame(BookingStatus::Pendente, $booking->fresh()->status);

        $this->reviewAs('recusar', $booking)->assertOk()->assertJsonPath('data.status', 'recusada');
    }

    public function test_only_the_space_responsible_can_review(): void
    {
        $booking = $this->pending();

        foreach (['aprovar', 'recusar'] as $action) {
            $this->reviewAs($action, $booking, $this->owner2)->assertForbidden();                          // responsável de outro espaço
            $this->reviewAs($action, $booking, $this->gestor, Profile::GESTOR)->assertForbidden();         // o gestor só observa
            $this->reviewAs($action, $booking, $this->volunteer, Profile::VOLUNTARIO)->assertForbidden();  // nem quem pediu

            $this->app['auth']->forgetGuards();
            $this->patchJson("/api/reservas/{$booking->id}/{$action}")->assertUnauthorized();
        }

        $this->assertSame(BookingStatus::Pendente, $booking->fresh()->status);
        $this->assertSame(0, $this->volunteer->notifications()->count());
    }

    public function test_unknown_booking_returns_404(): void
    {
        $this->patchJson('/api/reservas/9999/aprovar', [], $this->tokenFor($this->owner, Profile::RESPONSAVEL))
            ->assertNotFound();
    }

    public function test_responsible_approving_own_request_gets_no_notification(): void
    {
        $booking = $this->pending(['user_id' => $this->owner->id]);

        $this->reviewAs('aprovar', $booking)->assertOk()->assertJsonPath('data.status', 'confirmada');

        $this->assertSame(0, $this->owner->notifications()->count());
    }
}