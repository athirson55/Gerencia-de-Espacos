<?php

namespace Tests\Feature;

use App\Enums\SpaceCategory;
use App\Models\Profile;
use App\Models\Space;
use App\Models\User;
use Database\Seeders\ProfileSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class BookingAttendeesTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;
    private User $volunteer;
    private Space $space;

    protected function setUp(): void
    {
        parent::setUp();

        // Segunda-feira, 09/11/2026, 10:30
        Carbon::setTestNow('2026-11-09 10:30:00');

        $this->seed(ProfileSeeder::class);
        $this->owner = $this->makeUser('owner@test.com', '00000000001', Profile::RESPONSAVEL);
        $this->volunteer = $this->makeUser('vol@test.com', '00000000002', Profile::VOLUNTARIO);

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
        $user = User::create(['name' => $email, 'email' => $email, 'cpf' => $cpf, 'password' => 'password']);
        $user->profiles()->sync(Profile::where('slug', $profile)->pluck('id'));

        return $user;
    }

    private function tokenFor(User $user, string $profile): array
    {
        $this->app['auth']->forgetGuards();

        return ['Authorization' => 'Bearer '.$user->createToken('t', [$profile])->plainTextToken];
    }

    /** Terça-feira, 10/11/2026, 10h–12h, 25 pessoas, salvo se sobrescrito. */
    private function payload(array $override = []): array
    {
        return $override + [
            'space_id' => $this->space->id, 'date' => '2026-11-10',
            'start_time' => '10:00', 'end_time' => '12:00',
            'activity' => 'Aula', 'attendees' => 25,
        ];
    }

    private function book(array $payload)
    {
        return $this->postJson('/api/reservas', $payload, $this->tokenFor($this->volunteer, Profile::VOLUNTARIO));
    }

    public function test_stores_the_number_of_people(): void
    {
        $this->book($this->payload())
            ->assertCreated()
            ->assertJsonPath('data.attendees', 25);

        $this->assertDatabaseHas('bookings', ['space_id' => $this->space->id, 'attendees' => 25]);
    }

    public function test_attendees_cannot_exceed_the_space_capacity(): void
    {
        $this->book($this->payload(['attendees' => 31]))
            ->assertStatus(422)
            ->assertJsonPath('errors.attendees.0', 'Este espaço comporta no máximo 30 pessoas.');

        $this->assertDatabaseCount('bookings', 0);
    }

    public function test_attendees_equal_to_capacity_is_allowed(): void
    {
        $this->book($this->payload(['attendees' => 30]))->assertCreated();
    }

    public function test_attendees_is_required_and_must_be_a_positive_integer(): void
    {
        $missing = $this->payload();
        unset($missing['attendees']);
        $this->book($missing)->assertStatus(422)->assertJsonValidationErrors('attendees');

        foreach ([0, -3, 'abc', 2.5] as $invalid) {
            $this->book($this->payload(['attendees' => $invalid]))
                ->assertStatus(422)
                ->assertJsonValidationErrors('attendees');
        }

        $this->assertDatabaseCount('bookings', 0);
    }

    public function test_my_bookings_list_the_number_of_people(): void
    {
        $this->book($this->payload())->assertCreated();

        $this->getJson('/api/minhas-reservas', $this->tokenFor($this->volunteer, Profile::VOLUNTARIO))
            ->assertOk()
            ->assertJsonPath('data.0.attendees', 25);
    }

    public function test_can_change_the_number_of_people_within_the_capacity(): void
    {
        $id = $this->book($this->payload())->json('data.id');

        $this->patchJson("/api/reservas/{$id}", ['attendees' => 12], $this->tokenFor($this->volunteer, Profile::VOLUNTARIO))
            ->assertOk()
            ->assertJsonPath('data.attendees', 12);

        $this->patchJson("/api/reservas/{$id}", ['attendees' => 31], $this->tokenFor($this->volunteer, Profile::VOLUNTARIO))
            ->assertStatus(422)
            ->assertJsonValidationErrors('attendees');

        $this->assertDatabaseHas('bookings', ['id' => $id, 'attendees' => 12]);

        // Mudar só a atividade não mexe no número de pessoas
        $this->patchJson("/api/reservas/{$id}", ['activity' => 'Nova aula'], $this->tokenFor($this->volunteer, Profile::VOLUNTARIO))
            ->assertOk()
            ->assertJsonPath('data.attendees', 12);
    }
}