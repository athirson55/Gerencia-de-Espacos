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

class DashboardRealtimeTest extends TestCase
{
    use RefreshDatabase;

    private User $gestor;
    private User $owner;
    private User $owner2;
    private User $volunteer;
    private Space $sala;       // capacidade 30, do owner
    private Space $auditorio;  // capacidade 200, do owner2

    protected function setUp(): void
    {
        parent::setUp();

        // Segunda-feira, 09/11/2026, 10:30
        Carbon::setTestNow('2026-11-09 10:30:00');

        $this->seed(ProfileSeeder::class);
        $this->gestor = $this->makeUser('gestor@test.com', '00000000001', Profile::GESTOR);
        $this->owner = $this->makeUser('owner@test.com', '00000000002', Profile::RESPONSAVEL);
        $this->owner2 = $this->makeUser('owner2@test.com', '00000000003', Profile::RESPONSAVEL);
        $this->volunteer = $this->makeUser('vol@test.com', '00000000004', Profile::VOLUNTARIO);

        $this->sala = $this->makeSpace('Sala 101', 30, $this->owner);
        $this->auditorio = $this->makeSpace('Auditório', 200, $this->owner2);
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

    private function makeSpace(string $name, int $capacity, User $responsible, array $attrs = []): Space
    {
        return Space::create($attrs + [
            'name' => $name, 'category' => SpaceCategory::SalaDeAula, 'capacity' => $capacity,
            'location' => 'Bloco A', 'responsible_id' => $responsible->id,
            'opens_at' => '08:00', 'closes_at' => '18:00',
            'available_days' => [1, 2, 3, 4, 5], 'min_advance_days' => 1,
            'max_duration_hours' => 4, 'requires_approval' => false,
        ]);
    }

    private function booking(Space $space, string $date, string $start, string $end, BookingStatus $status = BookingStatus::Confirmada, ?int $attendees = 10): Booking
    {
        return Booking::create([
            'space_id' => $space->id, 'user_id' => $this->volunteer->id, 'date' => $date,
            'start_time' => $start, 'end_time' => $end, 'activity' => 'Aula', 'attendees' => $attendees, 'status' => $status,
        ]);
    }

    private function live(User $user, string $profile)
    {
        return $this->getJson('/api/dashboard/agora', $this->tokenFor($user, $profile));
    }

    public function test_counts_the_people_in_the_reservations_happening_now(): void
    {
        // Agora são 10:30
        $this->booking($this->sala, '2026-11-09', '10:00', '12:00', BookingStatus::Confirmada, 25);      // em uso
        $this->booking($this->sala, '2026-11-09', '08:00', '10:00', BookingStatus::Confirmada, 99);      // já terminou
        $this->booking($this->sala, '2026-11-09', '14:00', '16:00', BookingStatus::Confirmada, 10);      // ainda vai começar
        $this->booking($this->sala, '2026-11-09', '10:00', '12:00', BookingStatus::Cancelada, 77);       // cancelada
        $this->booking($this->auditorio, '2026-11-09', '10:00', '12:00', BookingStatus::Pendente, 100);  // ainda não aprovada
        $this->booking($this->auditorio, '2026-11-10', '09:00', '11:00', BookingStatus::Confirmada, 80); // amanhã

        $data = $this->live($this->gestor, Profile::GESTOR)->assertOk()->json('data');

        $this->assertEquals(25, $data['people_now']);
        $this->assertEquals(230, $data['capacity_total']);
        $this->assertEquals(10.9, $data['occupancy_rate']);
        $this->assertEquals(2, $data['spaces_total']);
        $this->assertEquals(1, $data['spaces_in_use']);
        $this->assertEquals(1, $data['pending_requests']);
        $this->assertNotEmpty($data['as_of']);

        $bySpace = collect($data['spaces'])->keyBy('name');

        $sala = $bySpace['Sala 101'];
        $this->assertTrue($sala['in_use']);
        $this->assertEquals(25, $sala['people_now']);
        $this->assertEquals(30, $sala['capacity']);
        $this->assertEquals(83.3, $sala['occupancy_rate']);
        $this->assertSame('Aula', $sala['current']['activity']);
        $this->assertSame('12:00', $sala['current']['end_time']);
        $this->assertEquals(25, $sala['current']['attendees']);
        $this->assertSame('2026-11-09', $sala['next']['date']);
        $this->assertSame('14:00', $sala['next']['start_time']);
        $this->assertEquals(10, $sala['next']['attendees']);

        $auditorio = $bySpace['Auditório'];
        $this->assertFalse($auditorio['in_use']);
        $this->assertEquals(0, $auditorio['people_now']);
        $this->assertNull($auditorio['current']);
        $this->assertSame('2026-11-10', $auditorio['next']['date']);
        $this->assertEquals(80, $auditorio['next']['attendees']);
    }

    public function test_start_and_end_boundaries(): void
    {
        $this->booking($this->sala, '2026-11-09', '09:00', '10:30', BookingStatus::Confirmada, 20);      // termina exatamente agora
        $this->booking($this->auditorio, '2026-11-09', '10:30', '11:30', BookingStatus::Confirmada, 50); // começa exatamente agora

        $spaces = collect($this->live($this->gestor, Profile::GESTOR)->assertOk()->json('data.spaces'))->keyBy('name');

        $this->assertFalse($spaces['Sala 101']['in_use']);
        $this->assertTrue($spaces['Auditório']['in_use']);
        $this->assertEquals(50, $spaces['Auditório']['people_now']);
    }

    public function test_old_reservations_without_the_number_count_as_zero_people(): void
    {
        $this->booking($this->sala, '2026-11-09', '10:00', '12:00', BookingStatus::Confirmada, null);

        $data = $this->live($this->gestor, Profile::GESTOR)->assertOk()->json('data');

        $this->assertEquals(1, $data['spaces_in_use']);
        $this->assertEquals(0, $data['people_now']);
    }

    public function test_manager_only_sees_their_own_spaces(): void
    {
        $this->booking($this->sala, '2026-11-09', '10:00', '12:00', BookingStatus::Confirmada, 25);
        $this->booking($this->auditorio, '2026-11-09', '10:00', '12:00', BookingStatus::Confirmada, 100);

        $mine = $this->live($this->owner, Profile::RESPONSAVEL)->assertOk()->json('data');
        $this->assertEquals(1, $mine['spaces_total']);
        $this->assertEquals(25, $mine['people_now']);
        $this->assertEquals(30, $mine['capacity_total']);
        $this->assertSame('Sala 101', $mine['spaces'][0]['name']);

        $theirs = $this->live($this->owner2, Profile::RESPONSAVEL)->assertOk()->json('data');
        $this->assertEquals(100, $theirs['people_now']);
        $this->assertSame('Auditório', $theirs['spaces'][0]['name']);

        $all = $this->live($this->gestor, Profile::GESTOR)->assertOk()->json('data');
        $this->assertEquals(125, $all['people_now']);
        $this->assertEquals(2, $all['spaces_in_use']);
    }

    public function test_inactive_spaces_are_left_out(): void
    {
        $inactive = $this->makeSpace('Antiga', 50, $this->owner, ['is_active' => false]);
        $this->booking($inactive, '2026-11-09', '10:00', '12:00', BookingStatus::Confirmada, 40);

        $data = $this->live($this->gestor, Profile::GESTOR)->assertOk()->json('data');

        $this->assertEquals(2, $data['spaces_total']);
        $this->assertEquals(0, $data['people_now']);
        $this->assertEquals(230, $data['capacity_total']);
    }

    public function test_pending_requests_count_only_today_and_future(): void
    {
        $this->booking($this->auditorio, '2026-11-02', '10:00', '12:00', BookingStatus::Pendente, 10); // passou
        $this->booking($this->auditorio, '2026-11-12', '10:00', '12:00', BookingStatus::Pendente, 10); // futura
        $this->booking($this->auditorio, '2026-11-13', '10:00', '12:00', BookingStatus::Confirmada, 10);

        $this->live($this->gestor, Profile::GESTOR)->assertOk()->assertJsonPath('data.pending_requests', 1);
    }

    public function test_quiet_day_returns_zeros(): void
    {
        $data = $this->live($this->gestor, Profile::GESTOR)->assertOk()->json('data');

        $this->assertEquals(0, $data['people_now']);
        $this->assertEquals(0.0, $data['occupancy_rate']);
        $this->assertEquals(0, $data['spaces_in_use']);
        $this->assertNull($data['spaces'][0]['next']);
    }

    public function test_access_by_profile(): void
    {
        $this->live($this->volunteer, Profile::VOLUNTARIO)->assertForbidden();

        $this->app['auth']->forgetGuards();
        $this->getJson('/api/dashboard/agora')->assertUnauthorized();
    }
}