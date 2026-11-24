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

class SpaceAvailabilityTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        // Segunda-feira, 09/11/2026, 10:30
        Carbon::setTestNow('2026-11-09 10:30:00');

        $this->seed(ProfileSeeder::class);
        $this->owner = $this->makeUser('owner@test.com', '00000000001', Profile::RESPONSAVEL);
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

    private function as(string $profile): array
    {
        static $n = 0;
        $n++;
        $this->app['auth']->forgetGuards();

        $user = $this->makeUser("{$profile}{$n}@test.com", str_pad((string) ($n + 100), 11, '0', STR_PAD_LEFT), $profile);

        return ['Authorization' => 'Bearer '.$user->createToken('t', [$profile])->plainTextToken];
    }

    private function makeSpace(array $attrs = []): Space
    {
        return Space::create($attrs + [
            'name' => 'Sala 101', 'category' => SpaceCategory::SalaDeAula, 'capacity' => 30,
            'location' => 'Bloco A', 'responsible_id' => $this->owner->id,
            'opens_at' => '08:00', 'closes_at' => '18:00',
            'available_days' => [1, 2, 3, 4, 5], 'min_advance_days' => 1,
        ]);
    }

    private function book(Space $space, string $date, string $start, string $end, BookingStatus $status): void
    {
        Booking::create([
            'space_id' => $space->id, 'user_id' => $this->owner->id, 'date' => $date,
            'start_time' => $start, 'end_time' => $end, 'activity' => 'Aula', 'attendees' => 10, 'status' => $status,
        ]);
    }

    private function query(Space $space, ?string $date, string $profile = Profile::VOLUNTARIO)
    {
        $qs = $date === null ? '' : "?data={$date}";

        return $this->getJson("/api/espacos/{$space->id}/disponibilidade{$qs}", $this->as($profile));
    }

    public function test_requires_authentication(): void
    {
        $space = $this->makeSpace();

        $this->getJson("/api/espacos/{$space->id}/disponibilidade?data=2026-11-10")->assertUnauthorized();
    }

    public function test_validates_date_param(): void
    {
        $space = $this->makeSpace();

        $this->query($space, null)->assertUnprocessable()->assertJsonValidationErrors('data');
        $this->query($space, '10/11/2026')->assertUnprocessable()->assertJsonValidationErrors('data');
        $this->query($space, '2026-02-30')->assertUnprocessable()->assertJsonValidationErrors('data');
    }

    public function test_unknown_space_returns_404(): void
    {
        $this->getJson('/api/espacos/9999/disponibilidade?data=2026-11-10', $this->as(Profile::VOLUNTARIO))
            ->assertNotFound();
    }

    public function test_returns_free_and_occupied_slots_ignoring_cancelled_and_other_dates(): void
    {
        $space = $this->makeSpace();
        $this->book($space, '2026-11-10', '09:00', '11:00', BookingStatus::Confirmada);
        $this->book($space, '2026-11-10', '10:00', '12:00', BookingStatus::Pendente);      // sobrepõe a anterior
        $this->book($space, '2026-11-10', '14:00', '15:00', BookingStatus::Cancelada);     // não ocupa
        $this->book($space, '2026-11-10', '16:00', '17:00', BookingStatus::Recusada);      // não ocupa
        $this->book($space, '2026-11-11', '08:00', '18:00', BookingStatus::Confirmada);    // outro dia

        $this->query($space, '2026-11-10')
            ->assertOk()
            ->assertJsonPath('data.available', true)
            ->assertJsonPath('data.reason', null)
            ->assertJsonPath('data.date', '2026-11-10')
            ->assertJsonPath('data.weekday', 2)
            ->assertJsonPath('data.opens_at', '08:00')
            ->assertJsonPath('data.closes_at', '18:00')
            ->assertJsonCount(2, 'data.occupied')
            ->assertJsonPath('data.occupied.0', ['start_time' => '09:00', 'end_time' => '11:00', 'status' => 'confirmada'])
            ->assertJsonPath('data.free_slots', [
                ['start_time' => '08:00', 'end_time' => '09:00'],
                ['start_time' => '12:00', 'end_time' => '18:00'],
            ]);
    }

    public function test_day_without_bookings_is_free_for_the_whole_window(): void
    {
        $space = $this->makeSpace();

        $this->query($space, '2026-11-10')
            ->assertOk()
            ->assertJsonPath('data.available', true)
            ->assertJsonPath('data.occupied', [])
            ->assertJsonPath('data.free_slots', [['start_time' => '08:00', 'end_time' => '18:00']]);
    }

    public function test_fully_booked_day_has_no_free_slots(): void
    {
        $space = $this->makeSpace();
        $this->book($space, '2026-11-10', '08:00', '18:00', BookingStatus::EmAndamento);

        $this->query($space, '2026-11-10')
            ->assertOk()
            ->assertJsonPath('data.available', false)
            ->assertJsonPath('data.reason', 'sem_horarios_livres')
            ->assertJsonPath('data.free_slots', []);
    }

    public function test_weekday_not_in_available_days(): void
    {
        $space = $this->makeSpace();

        $this->query($space, '2026-11-14')      // sábado
            ->assertOk()
            ->assertJsonPath('data.available', false)
            ->assertJsonPath('data.reason', 'dia_indisponivel')
            ->assertJsonPath('data.free_slots', []);
    }

    public function test_past_date_and_minimum_advance(): void
    {
        $space = $this->makeSpace(['min_advance_days' => 1]);

        $this->query($space, '2026-11-08')->assertJsonPath('data.reason', 'data_passada');
        $this->query($space, '2026-11-09')       // hoje, mas exige 1 dia de antecedência
            ->assertJsonPath('data.available', false)
            ->assertJsonPath('data.reason', 'antecedencia_minima');
    }

    public function test_today_only_offers_hours_from_now_on(): void
    {
        $space = $this->makeSpace(['min_advance_days' => 0]);
        $this->book($space, '2026-11-09', '14:00', '15:00', BookingStatus::Confirmada);

        // agora são 10:30
        $this->query($space, '2026-11-09')
            ->assertOk()
            ->assertJsonPath('data.available', true)
            ->assertJsonPath('data.free_slots', [
                ['start_time' => '10:30', 'end_time' => '14:00'],
                ['start_time' => '15:00', 'end_time' => '18:00'],
            ]);

        Carbon::setTestNow('2026-11-09 19:00:00');   // depois do fechamento
        $this->query($space, '2026-11-09')
            ->assertJsonPath('data.available', false)
            ->assertJsonPath('data.reason', 'sem_horarios_livres');
    }

    public function test_inactive_space_is_hidden_from_volunteers_but_reported_to_gestor(): void
    {
        $space = $this->makeSpace(['is_active' => false]);

        $this->query($space, '2026-11-10', Profile::VOLUNTARIO)->assertNotFound();
        $this->query($space, '2026-11-10', Profile::GESTOR)
            ->assertOk()
            ->assertJsonPath('data.available', false)
            ->assertJsonPath('data.reason', 'espaco_inativo');
    }
}
