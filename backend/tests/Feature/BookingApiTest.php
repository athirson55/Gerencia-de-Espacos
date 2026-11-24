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

class BookingApiTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;
    private User $volunteer;

    protected function setUp(): void
    {
        parent::setUp();

        // Segunda-feira, 09/11/2026, 10:30
        Carbon::setTestNow('2026-11-09 10:30:00');

        $this->seed(ProfileSeeder::class);
        $this->owner = $this->makeUser('owner@test.com', '00000000001', Profile::RESPONSAVEL);
        $this->volunteer = $this->makeUser('vol@test.com', '00000000002', Profile::VOLUNTARIO);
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

    /** Terça-feira, 10/11/2026, 10h–12h, salvo se sobrescrito. */
    private function payload(Space $space, array $override = []): array
    {
        return $override + [
            'space_id' => $space->id, 'date' => '2026-11-10',
            'start_time' => '10:00', 'end_time' => '12:00', 'activity' => 'Reunião de estudos', 'attendees' => 10,
        ];
    }

    private function book(array $payload, ?User $user = null, string $profile = Profile::VOLUNTARIO)
    {
        return $this->postJson('/api/reservas', $payload, $this->tokenFor($user ?? $this->volunteer, $profile));
    }

    private function existing(Space $space, string $date, string $start, string $end, BookingStatus $status, ?User $user = null): Booking
    {
        return Booking::create([
            'space_id' => $space->id, 'user_id' => ($user ?? $this->owner)->id, 'date' => $date,
            'start_time' => $start, 'end_time' => $end, 'activity' => 'Aula', 'attendees' => 10, 'status' => $status,
        ]);
    }

    public function test_requires_authentication(): void
    {
        $this->postJson('/api/reservas', [])->assertUnauthorized();
    }

    public function test_gestor_cannot_request_a_booking(): void
    {
        $gestor = $this->makeUser('gestor@test.com', '00000000003', Profile::GESTOR);

        $this->book($this->payload($this->makeSpace()), $gestor, Profile::GESTOR)->assertForbidden();
    }

    public function test_creates_confirmed_booking_when_space_does_not_require_approval(): void
    {
        $space = $this->makeSpace();

        $this->book($this->payload($space))
            ->assertCreated()
            ->assertJsonPath('data.status', 'confirmada')
            ->assertJsonPath('data.start_time', '10:00')
            ->assertJsonPath('data.space.name', 'Sala 101');

        $this->assertDatabaseHas('bookings', [
            'space_id' => $space->id, 'user_id' => $this->volunteer->id, 'status' => 'confirmada',
        ]);
    }

    public function test_creates_pending_booking_when_space_requires_approval(): void
    {
        $space = $this->makeSpace(['requires_approval' => true]);

        $this->book($this->payload($space))
            ->assertCreated()
            ->assertJsonPath('data.status', 'pendente');
    }

    public function test_rejects_overlapping_booking_with_409(): void
    {
        $space = $this->makeSpace();
        $this->existing($space, '2026-11-10', '10:00', '12:00', BookingStatus::Confirmada);

        $this->book($this->payload($space, ['start_time' => '11:00', 'end_time' => '13:00']))
            ->assertStatus(409)
            ->assertJsonPath('conflicts.0.start_time', '10:00')
            ->assertJsonPath('conflicts.0.end_time', '12:00');

        $this->assertDatabaseCount('bookings', 1);
    }

    public function test_rejects_identical_and_contained_slots(): void
    {
        $space = $this->makeSpace();
        $this->existing($space, '2026-11-10', '10:00', '14:00', BookingStatus::Confirmada);

        $this->book($this->payload($space, ['start_time' => '10:00', 'end_time' => '14:00']))->assertStatus(409);
        $this->book($this->payload($space, ['start_time' => '11:00', 'end_time' => '12:00']))->assertStatus(409);
        $this->book($this->payload($space, ['start_time' => '09:00', 'end_time' => '11:00']))->assertStatus(409);
    }

    public function test_pending_booking_also_blocks_the_slot(): void
    {
        $space = $this->makeSpace();
        $this->existing($space, '2026-11-10', '10:00', '12:00', BookingStatus::Pendente);

        $this->book($this->payload($space))->assertStatus(409);
    }

    public function test_cancelled_and_refused_bookings_do_not_block(): void
    {
        $space = $this->makeSpace();
        $this->existing($space, '2026-11-10', '10:00', '12:00', BookingStatus::Cancelada);
        $this->existing($space, '2026-11-10', '10:00', '12:00', BookingStatus::Recusada);

        $this->book($this->payload($space))->assertCreated();
    }

    public function test_back_to_back_bookings_are_allowed(): void
    {
        $space = $this->makeSpace();
        $this->existing($space, '2026-11-10', '10:00', '12:00', BookingStatus::Confirmada);

        $this->book($this->payload($space, ['start_time' => '12:00', 'end_time' => '14:00']))->assertCreated();
        $this->book($this->payload($space, ['start_time' => '08:00', 'end_time' => '10:00']))->assertCreated();
    }

    public function test_same_slot_in_another_space_is_allowed(): void
    {
        $space = $this->makeSpace();
        $other = $this->makeSpace(['name' => 'Sala 102']);
        $this->existing($space, '2026-11-10', '10:00', '12:00', BookingStatus::Confirmada);

        $this->book($this->payload($other))->assertCreated();
    }

    public function test_second_identical_request_fails_after_the_first_succeeds(): void
    {
        $space = $this->makeSpace();

        $this->book($this->payload($space))->assertCreated();
        $this->book($this->payload($space), $this->makeUser('outro@test.com', '00000000004', Profile::VOLUNTARIO))
            ->assertStatus(409);

        $this->assertDatabaseCount('bookings', 1);
    }

    public function test_space_rules_are_enforced(): void
    {
        $space = $this->makeSpace();

        // fora do horário de funcionamento
        $this->book($this->payload($space, ['start_time' => '07:00', 'end_time' => '09:00']))
            ->assertStatus(422)->assertJsonValidationErrors('start_time');

        // além da duração máxima (4h)
        $this->book($this->payload($space, ['start_time' => '08:00', 'end_time' => '14:00']))
            ->assertStatus(422)->assertJsonValidationErrors('end_time');

        // sábado: o espaço só funciona de segunda a sexta
        $this->book($this->payload($space, ['date' => '2026-11-14']))
            ->assertStatus(422)->assertJsonValidationErrors('date');

        // data passada
        $this->book($this->payload($space, ['date' => '2026-11-02']))
            ->assertStatus(422)->assertJsonValidationErrors('date');

        // antecedência mínima de 1 dia: hoje não pode
        $this->book($this->payload($space, ['date' => '2026-11-09', 'start_time' => '14:00', 'end_time' => '15:00']))
            ->assertStatus(422)->assertJsonValidationErrors('date');

        // término antes do início
        $this->book($this->payload($space, ['start_time' => '12:00', 'end_time' => '10:00']))
            ->assertStatus(422)->assertJsonValidationErrors('end_time');

        $this->assertDatabaseCount('bookings', 0);
    }

    public function test_cannot_start_in_the_past_today(): void
    {
        $space = $this->makeSpace(['min_advance_days' => 0]);

        // agora são 10:30
        $this->book($this->payload($space, ['date' => '2026-11-09', 'start_time' => '09:00', 'end_time' => '10:00']))
            ->assertStatus(422)->assertJsonValidationErrors('start_time');

        $this->book($this->payload($space, ['date' => '2026-11-09', 'start_time' => '14:00', 'end_time' => '15:00']))
            ->assertCreated();
    }

    public function test_inactive_space_cannot_be_booked(): void
    {
        $space = $this->makeSpace(['is_active' => false]);

        $this->book($this->payload($space))->assertStatus(422)->assertJsonValidationErrors('space_id');
    }

    public function test_required_fields(): void
    {
        $this->book([])->assertStatus(422)
            ->assertJsonValidationErrors(['space_id', 'date', 'start_time', 'end_time', 'activity']);
    }

    public function test_my_bookings_filters_active_and_history(): void
    {
        $space = $this->makeSpace();
        $me = $this->volunteer;

        $this->existing($space, '2026-11-09', '14:00', '16:00', BookingStatus::Confirmada, $me); // hoje, ainda vai acontecer -> ativa
        $this->existing($space, '2026-11-09', '08:00', '09:00', BookingStatus::Confirmada, $me); // hoje, já terminou -> histórico
        $this->existing($space, '2026-11-12', '10:00', '12:00', BookingStatus::Pendente, $me);   // futura pendente -> ativa
        $this->existing($space, '2026-11-13', '10:00', '12:00', BookingStatus::Cancelada, $me);  // cancelada -> histórico
        $this->existing($space, '2026-11-02', '10:00', '12:00', BookingStatus::Confirmada, $me); // semana passada -> histórico
        $this->existing($space, '2026-11-16', '10:00', '12:00', BookingStatus::Confirmada);      // de outra pessoa

        $this->getJson('/api/minhas-reservas?status=ativas', $this->tokenFor($me, Profile::VOLUNTARIO))
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.start_time', '14:00');

        $this->getJson('/api/minhas-reservas?status=historico', $this->tokenFor($me, Profile::VOLUNTARIO))
            ->assertOk()
            ->assertJsonCount(3, 'data')
            ->assertJsonPath('data.0.status', 'cancelada');

        $this->getJson('/api/minhas-reservas', $this->tokenFor($me, Profile::VOLUNTARIO))
            ->assertOk()
            ->assertJsonCount(5, 'data');
    }

    public function test_my_bookings_rejects_invalid_filter_and_requires_auth(): void
    {
        $this->getJson('/api/minhas-reservas')->assertUnauthorized();

        $this->getJson('/api/minhas-reservas?status=xyz', $this->tokenFor($this->volunteer, Profile::VOLUNTARIO))
            ->assertStatus(422)->assertJsonValidationErrors('status');
    }
}