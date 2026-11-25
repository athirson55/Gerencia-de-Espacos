<?php

namespace Tests\Feature;

use App\Enums\SpaceCategory;
use App\Models\AuditLog;
use App\Models\Profile;
use App\Models\Space;
use App\Models\User;
use Database\Seeders\ProfileSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class UserAdminTest extends TestCase
{
    use RefreshDatabase;

    private User $gestor;
    private User $owner;
    private User $volunteer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(ProfileSeeder::class);
        $this->gestor = $this->makeUser('Gestor Teste', 'gestor@test.com', '00000000001', [Profile::GESTOR]);
        $this->owner = $this->makeUser('Responsável Teste', 'owner@test.com', '00000000002', [Profile::RESPONSAVEL]);
        $this->volunteer = $this->makeUser('Voluntário Teste', 'vol@test.com', '00000000003', [Profile::VOLUNTARIO]);
    }

    private function makeUser(string $name, string $email, ?string $cpf, array $profiles): User
    {
        $user = User::create(['name' => $name, 'email' => $email, 'cpf' => $cpf, 'password' => 'password']);
        $user->profiles()->sync(Profile::whereIn('slug', $profiles)->pluck('id'));

        return $user;
    }

    private function tokenFor(User $user, string $profile): array
    {
        $this->app['auth']->forgetGuards();

        return ['Authorization' => 'Bearer '.$user->createToken('t', [$profile])->plainTextToken];
    }

    private function asGestor(): array
    {
        return $this->tokenFor($this->gestor, Profile::GESTOR);
    }

    private function validPayload(array $override = []): array
    {
        return $override + [
            'name' => 'Nova Pessoa', 'email' => 'nova@test.com', 'cpf' => '529.982.247-25',
            'password' => 'senha-segura-1', 'profiles' => [Profile::VOLUNTARIO],
        ];
    }

    private function giveSpace(User $owner): Space
    {
        return Space::create([
            'name' => 'Sala 101', 'category' => SpaceCategory::SalaDeAula, 'capacity' => 30,
            'location' => 'Bloco A', 'responsible_id' => $owner->id,
            'opens_at' => '08:00', 'closes_at' => '18:00',
            'available_days' => [1, 2, 3, 4, 5], 'min_advance_days' => 1,
            'max_duration_hours' => 4, 'requires_approval' => false,
        ]);
    }

    public function test_only_the_gestor_can_manage_users(): void
    {
        $this->getJson('/api/usuarios', $this->tokenFor($this->volunteer, Profile::VOLUNTARIO))->assertForbidden();
        $this->getJson('/api/usuarios', $this->tokenFor($this->owner, Profile::RESPONSAVEL))->assertForbidden();
        $this->postJson('/api/usuarios', $this->validPayload(), $this->tokenFor($this->owner, Profile::RESPONSAVEL))->assertForbidden();
        $this->patchJson("/api/usuarios/{$this->volunteer->id}", ['name' => 'X'], $this->tokenFor($this->volunteer, Profile::VOLUNTARIO))->assertForbidden();

        $this->app['auth']->forgetGuards();
        $this->getJson('/api/usuarios')->assertUnauthorized();

        $this->getJson('/api/usuarios', $this->asGestor())->assertOk();
        $this->assertDatabaseMissing('users', ['email' => 'nova@test.com']);
    }

    public function test_lists_users_with_profiles_and_a_masked_cpf(): void
    {
        $response = $this->getJson('/api/usuarios', $this->asGestor())
            ->assertOk()
            ->assertJsonCount(3, 'data');

        $owner = collect($response->json('data'))->firstWhere('email', 'owner@test.com');

        $this->assertSame(['responsavel'], $owner['profiles']);
        $this->assertSame('***.***.***-02', $owner['cpf']);
        $this->assertTrue($owner['is_active']);
        $this->assertArrayNotHasKey('password', $owner);
        $this->assertArrayNotHasKey('phone', $owner);
        $this->assertStringNotContainsString('00000000002', $response->getContent());
    }

    public function test_filters_by_search_profile_and_status(): void
    {
        $this->volunteer->update(['is_active' => false]);

        $this->getJson('/api/usuarios?search=VOLUNT', $this->asGestor())
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.email', 'vol@test.com');

        $this->getJson('/api/usuarios?search=owner@', $this->asGestor())
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.email', 'owner@test.com');

        $this->getJson('/api/usuarios?profile=responsavel', $this->asGestor())
            ->assertOk()->assertJsonCount(1, 'data');

        $this->getJson('/api/usuarios?profile=gestor', $this->asGestor())
            ->assertOk()->assertJsonCount(1, 'data');

        $this->getJson('/api/usuarios?status=inativos', $this->asGestor())
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.email', 'vol@test.com');

        $this->getJson('/api/usuarios?status=ativos', $this->asGestor())
            ->assertOk()->assertJsonCount(2, 'data');

        $this->getJson('/api/usuarios?per_page=2', $this->asGestor())
            ->assertOk()->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('meta.last_page', 2);

        $this->getJson('/api/usuarios?profile=xyz', $this->asGestor())
            ->assertStatus(422)->assertJsonValidationErrors('profile');
    }

    public function test_creates_a_user_who_can_log_in(): void
    {
        $this->postJson('/api/usuarios', $this->validPayload(['email' => 'Nova.Pessoa@Test.com']), $this->asGestor())
            ->assertCreated()
            ->assertJsonPath('data.email', 'nova.pessoa@test.com')
            ->assertJsonPath('data.cpf', '***.***.***-25')
            ->assertJsonPath('data.is_active', true)
            ->assertJsonPath('data.profiles', ['voluntario']);

        $user = User::where('email', 'nova.pessoa@test.com')->firstOrFail();
        $this->assertSame('52998224725', $user->cpf);
        $this->assertTrue(Hash::check('senha-segura-1', $user->password));
        $this->assertNotSame('senha-segura-1', $user->password);
        $this->assertSame(['voluntario'], $user->profiles()->pluck('slug')->all());

        $log = AuditLog::where('action', 'user.create')->first();
        $this->assertNotNull($log);
        $this->assertSame($this->gestor->id, $log->user_id);
        $this->assertSame($user->id, $log->details['user_id']);
        $this->assertStringNotContainsString('senha-segura-1', json_encode($log->details));

        $this->app['auth']->forgetGuards();
        $this->postJson('/api/auth/login', ['login' => 'nova.pessoa@test.com', 'password' => 'senha-segura-1'])
            ->assertOk()
            ->assertJsonPath('requires_profile_selection', false)
            ->assertJsonPath('active_profile.slug', 'voluntario');

        $this->app['auth']->forgetGuards();
        $this->postJson('/api/auth/login', ['login' => '529.982.247-25', 'password' => 'senha-segura-1'])->assertOk();
    }

    public function test_create_rejects_invalid_data(): void
    {
        User::create(['name' => 'Existente', 'email' => 'existente@test.com', 'cpf' => '11144477735', 'password' => 'password']);
        $before = User::count();

        $cases = [
            'email' => [['email' => 'VOL@test.com'], ['email' => 'nao-e-email'], ['email' => '']],
            'cpf' => [['cpf' => '111.444.777-35'], ['cpf' => '12345678900'], ['cpf' => '11111111111'], ['cpf' => '123']],
            'password' => [['password' => 'curta']],
            'name' => [['name' => '']],
            'profiles' => [['profiles' => []]],
            'profiles.0' => [['profiles' => ['gestor']], ['profiles' => ['admin']]],
        ];

        foreach ($cases as $field => $variants) {
            foreach ($variants as $override) {
                $this->postJson('/api/usuarios', $this->validPayload($override), $this->asGestor())
                    ->assertStatus(422)
                    ->assertJsonValidationErrors($field);
            }
        }

        $withoutProfiles = $this->validPayload();
        unset($withoutProfiles['profiles']);
        $this->postJson('/api/usuarios', $withoutProfiles, $this->asGestor())
            ->assertStatus(422)->assertJsonValidationErrors('profiles');

        $this->assertSame($before, User::count());
    }

    public function test_update_changes_the_profiles_and_revokes_the_old_tokens(): void
    {
        $this->volunteer->createToken('antigo', ['voluntario']);
        $this->assertSame(1, $this->volunteer->tokens()->count());

        $this->patchJson("/api/usuarios/{$this->volunteer->id}", ['profiles' => ['voluntario', 'responsavel']], $this->asGestor())
            ->assertOk()
            ->assertJsonPath('data.is_active', true);

        $this->assertEqualsCanonicalizing(['voluntario', 'responsavel'], $this->volunteer->profiles()->pluck('slug')->all());
        $this->assertSame(0, $this->volunteer->tokens()->count());
        $this->assertTrue(AuditLog::where('action', 'user.update')->where('user_id', $this->gestor->id)->exists());
    }

    public function test_the_gestor_profile_is_never_granted_or_removed_here(): void
    {
        $other = $this->makeUser('Outro Gestor', 'g2@test.com', null, [Profile::GESTOR, Profile::VOLUNTARIO]);

        $this->patchJson("/api/usuarios/{$other->id}", ['profiles' => ['responsavel']], $this->asGestor())->assertOk();

        $this->assertEqualsCanonicalizing(['gestor', 'responsavel'], $other->profiles()->pluck('slug')->all());

        $this->patchJson("/api/usuarios/{$this->volunteer->id}", ['profiles' => ['gestor']], $this->asGestor())
            ->assertStatus(422)->assertJsonValidationErrors('profiles.0');

        $this->assertSame(['voluntario'], $this->volunteer->profiles()->pluck('slug')->all());
    }

    public function test_deactivating_blocks_the_login_and_reactivating_restores_it(): void
    {
        $this->volunteer->createToken('antigo', ['voluntario']);

        $this->patchJson("/api/usuarios/{$this->volunteer->id}", ['is_active' => false], $this->asGestor())
            ->assertOk()->assertJsonPath('data.is_active', false);

        $this->assertSame(0, $this->volunteer->tokens()->count());

        $this->app['auth']->forgetGuards();
        $this->postJson('/api/auth/login', ['login' => 'vol@test.com', 'password' => 'password'])->assertForbidden();

        $this->patchJson("/api/usuarios/{$this->volunteer->id}", ['is_active' => true], $this->asGestor())->assertOk();

        $this->app['auth']->forgetGuards();
        $this->postJson('/api/auth/login', ['login' => 'vol@test.com', 'password' => 'password'])->assertOk();
    }

    public function test_gestor_can_reset_a_password(): void
    {
        $this->volunteer->createToken('antigo', ['voluntario']);

        $this->patchJson("/api/usuarios/{$this->volunteer->id}", ['password' => 'curta'], $this->asGestor())
            ->assertStatus(422)->assertJsonValidationErrors('password');

        $this->patchJson("/api/usuarios/{$this->volunteer->id}", ['password' => 'nova-senha-123'], $this->asGestor())->assertOk();

        $this->assertSame(0, $this->volunteer->tokens()->count());

        $this->app['auth']->forgetGuards();
        $this->postJson('/api/auth/login', ['login' => 'vol@test.com', 'password' => 'password'])->assertStatus(401);

        $this->app['auth']->forgetGuards();
        $this->postJson('/api/auth/login', ['login' => 'vol@test.com', 'password' => 'nova-senha-123'])->assertOk();

        $log = AuditLog::where('action', 'user.update')->latest('id')->first();
        $this->assertTrue($log->details['password_reset']);
        $this->assertStringNotContainsString('nova-senha-123', json_encode($log->details));
    }

    public function test_gestor_cannot_deactivate_themself_and_keeps_the_session_when_changing_the_password(): void
    {
        $this->patchJson("/api/usuarios/{$this->gestor->id}", ['is_active' => false], $this->asGestor())
            ->assertStatus(422)->assertJsonValidationErrors('is_active');
        $this->assertTrue($this->gestor->fresh()->is_active);

        $headers = $this->asGestor();
        $this->gestor->createToken('outro-dispositivo', ['gestor']);

        $this->patchJson("/api/usuarios/{$this->gestor->id}", ['password' => 'minha-nova-senha'], $headers)->assertOk();

        // a sessão atual continua valendo; as outras são encerradas
        $this->assertSame(1, $this->gestor->tokens()->count());

        $this->app['auth']->forgetGuards();
        $this->getJson('/api/auth/me', $headers)->assertOk();
    }

    public function test_a_space_responsible_cannot_lose_the_role_or_be_deactivated(): void
    {
        $this->giveSpace($this->owner);

        $this->patchJson("/api/usuarios/{$this->owner->id}", ['is_active' => false], $this->asGestor())
            ->assertStatus(422)->assertJsonValidationErrors('is_active');

        $this->patchJson("/api/usuarios/{$this->owner->id}", ['profiles' => ['voluntario']], $this->asGestor())
            ->assertStatus(422)->assertJsonValidationErrors('profiles');

        $this->assertTrue($this->owner->fresh()->is_active);
        $this->assertSame(['responsavel'], $this->owner->profiles()->pluck('slug')->all());

        // Sem espaços sob a responsabilidade, pode
        $free = $this->makeUser('Livre', 'livre@test.com', null, [Profile::RESPONSAVEL]);
        $this->patchJson("/api/usuarios/{$free->id}", ['is_active' => false], $this->asGestor())->assertOk();
        $this->assertFalse($free->fresh()->is_active);
    }

    public function test_update_validations(): void
    {
        $url = "/api/usuarios/{$this->volunteer->id}";

        // e-mail de outra pessoa
        $this->patchJson($url, ['email' => 'OWNER@test.com'], $this->asGestor())
            ->assertStatus(422)->assertJsonValidationErrors('email');

        // o próprio e-mail, com outra grafia, não conta como duplicado
        $this->patchJson($url, ['email' => 'VOL@test.com', 'name' => 'Nome Novo'], $this->asGestor())
            ->assertOk()
            ->assertJsonPath('data.name', 'Nome Novo')
            ->assertJsonPath('data.email', 'vol@test.com');

        $this->patchJson($url, ['cpf' => '12345678900'], $this->asGestor())
            ->assertStatus(422)->assertJsonValidationErrors('cpf');

        $this->patchJson($url, ['cpf' => '529.982.247-25'], $this->asGestor())
            ->assertOk()->assertJsonPath('data.cpf', '***.***.***-25');
        $this->assertSame('52998224725', $this->volunteer->fresh()->cpf);

        $this->patchJson($url, ['profiles' => []], $this->asGestor())
            ->assertStatus(422)->assertJsonValidationErrors('profiles');

        $this->patchJson($url, ['is_active' => 'talvez'], $this->asGestor())
            ->assertStatus(422)->assertJsonValidationErrors('is_active');

        $this->patchJson('/api/usuarios/9999', ['name' => 'X'], $this->asGestor())->assertNotFound();
    }
}