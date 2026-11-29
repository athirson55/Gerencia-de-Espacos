<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Enums\SpaceCategory;
use App\Models\Booking;
use App\Models\Profile;
use App\Models\Space;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\ProfileSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SpaceManagementTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $email, string $profile, ?string $phone = null): User
    {
        $user = User::create([
            'name' => ucfirst(strtok($email, '@')),
            'email' => $email,
            'phone' => $phone,
            'password' => 'password',
        ]);
        $user->profiles()->sync(Profile::where('slug', $profile)->pluck('id'));

        return $user;
    }

    private function token(User $user, string $profile): array
    {
        $this->app['auth']->forgetGuards();

        return ['Authorization' => 'Bearer '.$user->createToken('space-management', [$profile])->plainTextToken];
    }

    private function space(User $responsible): Space
    {
        return Space::create([
            'name' => 'Sala Ninho',
            'category' => SpaceCategory::Outros,
            'capacity' => 4,
            'location' => 'Sala 1',
            'responsible_id' => $responsible->id,
            'opens_at' => '08:00',
            'closes_at' => '18:00',
            'available_days' => [1, 2, 3, 4, 5, 6, 7],
            'min_advance_days' => 0,
            'max_duration_hours' => 2,
            'requires_approval' => false,
            'is_active' => true,
        ]);
    }

    private function booking(Space $space, User $person, CarbonImmutable $date, string $status, string $start = '09:00', string $end = '10:00'): Booking
    {
        return Booking::create([
            'space_id' => $space->id,
            'user_id' => $person->id,
            'date' => $date->toDateString(),
            'start_time' => $start,
            'end_time' => $end,
            'activity' => 'Atendimento',
            'attendees' => 1,
            'status' => $status,
        ]);
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ProfileSeeder::class);
    }

    public function test_dashboard_aggregates_distinct_requesters_and_completion_by_period(): void
    {
        $responsible = $this->user('room-manager@test.com', Profile::RESPONSAVEL);
        $manager = $this->user('system-manager@test.com', Profile::GESTOR);
        $requester = $this->user('requester@test.com', Profile::VOLUNTARIO);
        $space = $this->space($responsible);
        $today = today()->toImmutable();

        $this->booking($space, $requester, $today->subDay(), BookingStatus::Confirmada->value);
        $this->booking($space, $requester, $today->addDay(), BookingStatus::Pendente->value, '11:00', '12:00');
        $this->booking($space, $requester, $today->addDays(2), BookingStatus::Confirmada->value, '13:00', '14:00');
        $this->booking($space, $requester, $today->addDays(3), BookingStatus::Cancelada->value, '15:00', '16:00');

        $this->getJson('/api/dashboard/salas?from='.$today->subDay()->toDateString().'&to='.$today->addDays(3)->toDateString(), $this->token($manager, Profile::GESTOR))
            ->assertOk()
            ->assertJsonPath('data.0.reservation_count', 4)
            ->assertJsonPath('data.0.distinct_people', 1)
            ->assertJsonPath('data.0.by_status.concluida', 1)
            ->assertJsonPath('data.0.by_status.confirmada', 1)
            ->assertJsonPath('data.0.by_status.pendente', 1)
            ->assertJsonPath('data.0.by_status.cancelada', 1);
    }

    public function test_only_manager_or_the_room_responsible_can_read_personal_room_details(): void
    {
        $responsible = $this->user('room-manager-2@test.com', Profile::RESPONSAVEL);
        $otherResponsible = $this->user('other-room-manager@test.com', Profile::RESPONSAVEL);
        $manager = $this->user('system-manager-2@test.com', Profile::GESTOR);
        $volunteer = $this->user('volunteer@test.com', Profile::VOLUNTARIO);
        $requester = $this->user('requester-phone@test.com', Profile::VOLUNTARIO, '11999990000');
        $space = $this->space($responsible);
        $today = today()->toImmutable();
        $this->booking($space, $requester, $today->addDay(), BookingStatus::Pendente->value);
        $this->booking($space, $requester, $today->addDays(2), BookingStatus::Confirmada->value, '11:00', '12:00');
        $url = '/api/espacos/'.$space->id.'/gestao?from='.$today->toDateString().'&to='.$today->addDays(2)->toDateString().'&per_page=1';

        $this->getJson($url, $this->token($manager, Profile::GESTOR))
            ->assertOk()
            ->assertJsonPath('data.summary.total', 2)
            ->assertJsonPath('data.summary.distinct_people', 1)
            ->assertJsonPath('data.bookings.meta.total', 2)
            ->assertJsonPath('data.bookings.data.0.requester.phone', '11999990000')
            ->assertJsonMissingPath('data.bookings.data.0.notes');

        $this->getJson($url, $this->token($responsible, Profile::RESPONSAVEL))->assertOk();
        $this->getJson($url, $this->token($otherResponsible, Profile::RESPONSAVEL))->assertNotFound();
        $this->getJson($url, $this->token($volunteer, Profile::VOLUNTARIO))->assertForbidden();
    }

    public function test_employee_needs_people_permission_to_read_requester_details(): void
    {
        $employee = $this->user('employee-room@test.com', Profile::FUNCIONARIO);
        $employee->forceFill(['permissions' => [
            'dashboard.view', 'bookings.view',
        ]])->save();
        $requester = $this->user('private-requester@test.com', Profile::VOLUNTARIO, '11988887777');
        $space = $this->space($employee);
        $today = today()->toImmutable();
        $this->booking($space, $requester, $today->addDay(), BookingStatus::Pendente->value);
        $headers = $this->token($employee, Profile::FUNCIONARIO);

        $this->getJson('/api/reservas/recentes?per_page=10', $headers)
            ->assertOk()
            ->assertJsonPath('data.0.user', null)
            ->assertJsonMissing(['activity' => 'Atendimento']);

        $this->getJson('/api/espacos/'.$space->id.'/gestao', $headers)->assertForbidden();

        $employee->forceFill(['permissions' => ['dashboard.view', 'bookings.view', 'bookings.people.view']])->save();

        $this->getJson('/api/espacos/'.$space->id.'/gestao', $headers)
            ->assertOk()
            ->assertJsonPath('data.bookings.data.0.requester.name', $requester->name)
            ->assertJsonPath('data.bookings.data.0.requester.phone', '11988887777');
    }
}
