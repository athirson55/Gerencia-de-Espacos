<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Enums\SpaceCategory;
use App\Models\Amenity;
use App\Models\Booking;
use App\Models\Profile;
use App\Models\Space;
use App\Models\User;
use Database\Seeders\AmenitySeeder;
use Database\Seeders\ProfileSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SpaceApiTest extends TestCase
{
    use RefreshDatabase;

    private User $responsavel;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([ProfileSeeder::class, AmenitySeeder::class]);
        $this->responsavel = $this->makeUser('resp@test.com', '22222222222', [Profile::RESPONSAVEL]);
    }

    private function makeUser(string $email, string $cpf, array $profiles): User
    {
        $user = User::create(['name' => $email, 'email' => $email, 'cpf' => $cpf, 'password' => 'password']);
        $user->profiles()->sync(Profile::whereIn('slug', $profiles)->pluck('id'));

        return $user;
    }

    /** Header com token já no perfil escolhido (ability = slug do perfil). */
    private function as(string $profile): array
    {
        static $n = 0;
        $n++;

        // O guard do Sanctum guarda o usuário da requisição anterior dentro do mesmo teste
        $this->app['auth']->forgetGuards();

        $user = $this->makeUser("{$profile}{$n}@test.com", str_pad((string) $n, 11, '0', STR_PAD_LEFT), [$profile]);

        return ['Authorization' => 'Bearer '.$user->createToken('t', [$profile])->plainTextToken];
    }

    private function makeSpace(array $attrs = [], array $amenities = []): Space
    {
        $space = Space::create($attrs + [
            'name' => 'Sala 101', 'category' => SpaceCategory::SalaDeAula, 'capacity' => 30,
            'location' => 'Bloco A', 'responsible_id' => $this->responsavel->id,
            'available_days' => [1, 2, 3, 4, 5],
        ]);
        $space->amenities()->sync(Amenity::whereIn('name', $amenities)->pluck('id'));

        return $space;
    }

    private function payload(array $override = []): array
    {
        return $override + [
            'name' => 'Laboratório 2', 'category' => 'laboratorio', 'capacity' => 25,
            'location' => 'Bloco C', 'responsible_id' => $this->responsavel->id,
            'opens_at' => '08:00', 'closes_at' => '18:00', 'available_days' => [1, 2, 3],
            'min_advance_days' => 1, 'max_duration_hours' => 4, 'requires_approval' => false,
            'amenities' => Amenity::whereIn('name', ['Wi-Fi', 'Computadores'])->pluck('id')->all(),
            'rules' => ['Manter o ambiente limpo', 'Respeitar o horário'],
        ];
    }

    public function test_listing_requires_authentication(): void
    {
        $this->getJson('/api/espacos')->assertUnauthorized();
    }

    public function test_profile_selection_token_cannot_list_spaces(): void
    {
        $user = $this->makeUser('multi@test.com', '99999999999', [Profile::GESTOR, Profile::VOLUNTARIO]);
        $pending = $user->createToken('select-profile', ['select-profile'])->plainTextToken;

        $this->withToken($pending)->getJson('/api/espacos')->assertForbidden();
    }

    public function test_index_returns_capacity_and_amenities(): void
    {
        $this->makeSpace(['name' => 'Sala 101'], ['Wi-Fi', 'Projetor', 'Ar-condicionado']);

        $this->getJson('/api/espacos', $this->as(Profile::VOLUNTARIO))
            ->assertOk()
            ->assertJsonPath('data.0.name', 'Sala 101')
            ->assertJsonPath('data.0.capacity', 30)
            ->assertJsonPath('data.0.category', 'sala_de_aula')
            ->assertJsonCount(3, 'data.0.amenities')
            ->assertJsonFragment(['name' => 'Wi-Fi'])
            ->assertJsonFragment(['name' => 'Projetor'])
            ->assertJsonFragment(['name' => 'Ar-condicionado']);
    }

    public function test_index_filters_by_capacity_category_and_amenities(): void
    {
        $this->makeSpace(['name' => 'Sala 101', 'capacity' => 30], ['Wi-Fi', 'Projetor']);
        $this->makeSpace(['name' => 'Auditório', 'category' => SpaceCategory::Auditorio, 'capacity' => 200], ['Projetor']);
        $headers = $this->as(Profile::VOLUNTARIO);

        $this->getJson('/api/espacos?min_capacity=100', $headers)
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Auditório');

        $this->getJson('/api/espacos?category=auditorio', $headers)
            ->assertOk()->assertJsonCount(1, 'data');

        $this->getJson('/api/espacos?amenities[]=Wi-Fi&amenities[]=Projetor', $headers)
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Sala 101');

        $this->getJson('/api/espacos?category=banana', $headers)->assertUnprocessable();
    }

    public function test_inactive_spaces_are_only_visible_to_gestor(): void
    {
        $inactive = $this->makeSpace(['name' => 'Fechada', 'is_active' => false]);

        $this->getJson('/api/espacos', $this->as(Profile::VOLUNTARIO))->assertJsonCount(0, 'data');
        $this->getJson("/api/espacos/{$inactive->id}", $this->as(Profile::RESPONSAVEL))->assertNotFound();

        $this->getJson('/api/espacos', $this->as(Profile::GESTOR))->assertJsonCount(1, 'data');
        $this->getJson("/api/espacos/{$inactive->id}", $this->as(Profile::GESTOR))->assertOk();
    }

    public function test_show_returns_details(): void
    {
        $space = $this->makeSpace(['opens_at' => '08:00', 'closes_at' => '22:00'], ['Wi-Fi', 'Projetor']);
        $space->rules()->create(['description' => 'Manter o ambiente limpo', 'position' => 1]);

        $this->getJson("/api/espacos/{$space->id}", $this->as(Profile::VOLUNTARIO))
            ->assertOk()
            ->assertJsonPath('data.id', $space->id)
            ->assertJsonPath('data.capacity', 30)
            ->assertJsonPath('data.opens_at', '08:00')
            ->assertJsonPath('data.available_days', [1, 2, 3, 4, 5])
            ->assertJsonPath('data.responsible.id', $this->responsavel->id)
            ->assertJsonPath('data.rules', ['Manter o ambiente limpo'])
            ->assertJsonCount(2, 'data.amenities');

        $this->getJson('/api/espacos/9999', $this->as(Profile::VOLUNTARIO))->assertNotFound();
    }

    public function test_only_gestor_can_create_update_and_delete(): void
    {
        $space = $this->makeSpace();
        $voluntario = $this->as(Profile::VOLUNTARIO);

        $this->postJson('/api/espacos', $this->payload(), $voluntario)->assertForbidden();
        $this->putJson("/api/espacos/{$space->id}", ['capacity' => 10], $voluntario)->assertForbidden();
        $this->deleteJson("/api/espacos/{$space->id}", [], $voluntario)->assertForbidden();
    }

    public function test_gestor_creates_space_with_amenities_and_rules(): void
    {
        $this->postJson('/api/espacos', $this->payload(), $this->as(Profile::GESTOR))
            ->assertCreated()
            ->assertJsonPath('data.name', 'Laboratório 2')
            ->assertJsonPath('data.category', 'laboratorio')
            ->assertJsonCount(2, 'data.amenities')
            ->assertJsonPath('data.rules', ['Manter o ambiente limpo', 'Respeitar o horário']);

        $this->assertDatabaseHas('spaces', ['name' => 'Laboratório 2', 'capacity' => 25]);
    }

    public function test_store_validates_input(): void
    {
        $this->postJson('/api/espacos', $this->payload([
            'capacity' => 0, 'category' => 'nada', 'closes_at' => '07:00',
            'available_days' => [8], 'amenities' => [9999],
        ]), $this->as(Profile::GESTOR))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['capacity', 'category', 'closes_at', 'available_days.0', 'amenities.0']);
    }

    public function test_gestor_updates_partially_and_replaces_amenities(): void
    {
        $space = $this->makeSpace([], ['Wi-Fi']);
        $headers = $this->as(Profile::GESTOR);
        $tv = Amenity::where('name', 'TV')->value('id');

        $this->patchJson("/api/espacos/{$space->id}", ['capacity' => 45, 'amenities' => [$tv]], $headers)
            ->assertOk()
            ->assertJsonPath('data.capacity', 45)
            ->assertJsonPath('data.name', 'Sala 101')
            ->assertJsonCount(1, 'data.amenities')
            ->assertJsonPath('data.amenities.0.name', 'TV');

        // só closes_at antes do opens_at já salvo (08:00) deve falhar
        $this->patchJson("/api/espacos/{$space->id}", ['closes_at' => '07:00'], $headers)
            ->assertUnprocessable()->assertJsonValidationErrors('closes_at');
    }

    public function test_delete_is_soft_and_blocked_by_upcoming_bookings(): void
    {
        $headers = $this->as(Profile::GESTOR);
        $busy = $this->makeSpace(['name' => 'Ocupada']);
        Booking::create([
            'space_id' => $busy->id, 'user_id' => $this->responsavel->id,
            'date' => now()->addDays(3)->toDateString(), 'start_time' => '09:00', 'end_time' => '11:00',
            'activity' => 'Aula', 'attendees' => 10, 'status' => BookingStatus::Confirmada,
        ]);

        $this->deleteJson("/api/espacos/{$busy->id}", [], $headers)->assertStatus(409);
        $this->assertNotSoftDeleted($busy);

        $free = $this->makeSpace(['name' => 'Livre']);
        $this->deleteJson("/api/espacos/{$free->id}", [], $headers)->assertNoContent();
        $this->assertSoftDeleted($free);
    }
}
