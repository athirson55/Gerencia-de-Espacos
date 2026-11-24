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

class DashboardMetricsTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;
    private User $owner2;
    private User $volunteer;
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
        $this->gestor = $this->makeUser('gestor@test.com', '00000000004', Profile::GESTOR);

        // Funciona de segunda a sexta, das 08h às 18h => 10h por dia (4h de manhã + 6h de tarde)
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

    private function booking(Space $space, string $date, string $start, string $end, BookingStatus $status = BookingStatus::Confirmada): Booking
    {
        return Booking::create([
            'space_id' => $space->id, 'user_id' => $this->volunteer->id, 'date' => $date,
            'start_time' => $start, 'end_time' => $end, 'activity' => 'Aula', 'attendees' => 10, 'status' => $status,
        ]);
    }

    private function metrics(string $query, User $user, string $profile)
    {
        return $this->getJson('/api/dashboard/metricas'.$query, $this->tokenFor($user, $profile));
    }

    public function test_gestor_gets_all_metrics(): void
    {
        // Semana atual (09 a 13/11): capacidade = 5 dias x 10h = 3000 min (manhã 1200, tarde 1800, noite 0)
        $this->booking($this->space, '2026-11-10', '10:00', '12:00');                                  // manhã 120
        $this->booking($this->space, '2026-11-11', '14:00', '16:00', BookingStatus::Pendente);          // tarde 120 (pendente conta)
        $this->booking($this->space, '2026-11-12', '11:00', '13:00');                                  // manhã 60 + tarde 60
        $this->booking($this->space, '2026-11-12', '14:00', '16:00', BookingStatus::Cancelada);         // não conta

        // Semana anterior (02 a 06/11)
        $this->booking($this->space, '2026-11-03', '10:00', '12:00');                                  // 120

        $response = $this->metrics('?from=2026-11-09&to=2026-11-15', $this->gestor, Profile::GESTOR)->assertOk();

        $response->assertJsonPath('data.period.from', '2026-11-09')
            ->assertJsonPath('data.period.previous_from', '2026-11-02')
            ->assertJsonPath('data.period.previous_to', '2026-11-08');

        $data = $response->json('data');

        $this->assertEquals(3, $data['total_bookings']['value']);
        $this->assertEquals(1, $data['total_bookings']['previous']);
        $this->assertEquals(200.0, $data['total_bookings']['change_percent']);

        $this->assertEquals(1, $data['pending_requests']['value']);
        $this->assertEquals(0, $data['pending_requests']['previous']);
        $this->assertNull($data['pending_requests']['change_percent']);

        $this->assertEquals(12.0, $data['occupancy_rate']['value']);     // 360 / 3000
        $this->assertEquals(4.0, $data['occupancy_rate']['previous']);   // 120 / 3000
        $this->assertEquals(8.0, $data['occupancy_rate']['change_points']);

        $this->assertEquals(15.0, $data['occupancy_by_shift']['manha']); // 180 / 1200
        $this->assertEquals(10.0, $data['occupancy_by_shift']['tarde']); // 180 / 1800
        $this->assertEquals(0.0, $data['occupancy_by_shift']['noite']);

        $this->assertCount(1, $data['featured_spaces']);
        $this->assertEquals($this->space->id, $data['featured_spaces'][0]['id']);
        $this->assertEquals('sala_de_aula', $data['featured_spaces'][0]['category']);
        $this->assertEquals(12.0, $data['featured_spaces'][0]['occupancy_rate']);
        $this->assertEquals(3, $data['featured_spaces'][0]['bookings']);
    }

    public function test_default_period_is_the_current_month(): void
    {
        $this->metrics('', $this->gestor, Profile::GESTOR)
            ->assertOk()
            ->assertJsonPath('data.period.from', '2026-11-01')
            ->assertJsonPath('data.period.to', '2026-11-30');
    }

        public function test_lists_every_active_space_with_its_totals(): void
    {
        $this->makeSpace(['name' => 'Sala 102']);
        $this->booking($this->space, '2026-11-10', '10:00', '12:00');

        $data = $this->metrics('?from=2026-11-09&to=2026-11-15', $this->gestor, Profile::GESTOR)
            ->assertOk()->json('data');

        $this->assertCount(2, $data['spaces']);
        $bySpace = collect($data['spaces'])->keyBy('name');
        $this->assertEquals(1, $bySpace['Sala 101']['bookings']);
        $this->assertEquals(30, $bySpace['Sala 101']['capacity']);
        $this->assertEquals(0, $bySpace['Sala 102']['bookings']);
    }

    public function test_featured_spaces_are_ranked_by_occupancy(): void
    {
        $other = $this->makeSpace(['name' => 'Sala 102']);

        $this->booking($this->space, '2026-11-10', '08:00', '10:00');
        $this->booking($other, '2026-11-10', '08:00', '12:00');
        $this->booking($other, '2026-11-11', '08:00', '12:00');

        $data = $this->metrics('?from=2026-11-09&to=2026-11-13&limit=1', $this->gestor, Profile::GESTOR)
            ->assertOk()->json('data');

        $this->assertCount(1, $data['featured_spaces']);
        $this->assertEquals('Sala 102', $data['featured_spaces'][0]['name']);
    }

    public function test_manager_sees_only_own_spaces(): void
    {
        $spaceB = $this->makeSpace(['name' => 'Auditório'], $this->owner2);

        $this->booking($this->space, '2026-11-10', '10:00', '12:00');
        $this->booking($this->space, '2026-11-11', '10:00', '12:00');
        $this->booking($spaceB, '2026-11-10', '10:00', '12:00');

        $mine = $this->metrics('?from=2026-11-09&to=2026-11-13', $this->owner, Profile::RESPONSAVEL)
            ->assertOk()->json('data');
        $this->assertEquals(2, $mine['total_bookings']['value']);

        $theirs = $this->metrics('?from=2026-11-09&to=2026-11-13', $this->owner2, Profile::RESPONSAVEL)
            ->assertOk()->json('data');
        $this->assertEquals(1, $theirs['total_bookings']['value']);

        $all = $this->metrics('?from=2026-11-09&to=2026-11-13', $this->gestor, Profile::GESTOR)
            ->assertOk()->json('data');
        $this->assertEquals(3, $all['total_bookings']['value']);
    }

    public function test_empty_period_returns_zeros(): void
    {
        $data = $this->metrics('?from=2026-12-01&to=2026-12-07', $this->gestor, Profile::GESTOR)
            ->assertOk()->json('data');

        $this->assertEquals(0, $data['total_bookings']['value']);
        $this->assertNull($data['total_bookings']['change_percent']);
        $this->assertEquals(0.0, $data['occupancy_rate']['value']);
        $this->assertEquals(0.0, $data['occupancy_by_shift']['manha']);
        $this->assertSame([], $data['featured_spaces']);
    }

    public function test_not_available_to_volunteers_or_anonymous(): void
    {
        $this->metrics('', $this->volunteer, Profile::VOLUNTARIO)->assertForbidden();

        $this->app['auth']->forgetGuards();
        $this->getJson('/api/dashboard/metricas')->assertUnauthorized();
    }

    public function test_validates_filters(): void
    {
        $this->metrics('?from=2026-11-20&to=2026-11-10', $this->gestor, Profile::GESTOR)
            ->assertStatus(422)->assertJsonValidationErrors('to');

        $this->metrics('?from=2024-01-01&to=2026-11-10', $this->gestor, Profile::GESTOR)
            ->assertStatus(422)->assertJsonValidationErrors('to');

        $this->metrics('?limit=0', $this->gestor, Profile::GESTOR)
            ->assertStatus(422)->assertJsonValidationErrors('limit');

        $this->metrics('?from=10-11-2026', $this->gestor, Profile::GESTOR)
            ->assertStatus(422)->assertJsonValidationErrors('from');
    }
}