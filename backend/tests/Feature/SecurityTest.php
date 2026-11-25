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

class SecurityTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<string, User> um usuário por perfil */
    private array $users = [];
    private Space $space;
    private Booking $booking;

    protected function setUp(): void
    {
        parent::setUp();

        // Segunda-feira, 09/11/2026, 10:30
        Carbon::setTestNow('2026-11-09 10:30:00');
        $this->seed(ProfileSeeder::class);

        $n = 0;
        foreach ([Profile::GESTOR, Profile::RESPONSAVEL, Profile::VOLUNTARIO] as $profile) {
            $n++;
            $this->users[$profile] = $this->makeUser("{$profile}@test.com", str_pad((string) $n, 11, '0', STR_PAD_LEFT), [$profile]);
        }

        $this->space = Space::create([
            'name' => 'Sala 101', 'category' => SpaceCategory::SalaDeAula, 'capacity' => 30,
            'location' => 'Bloco A', 'responsible_id' => $this->users[Profile::RESPONSAVEL]->id,
            'opens_at' => '08:00', 'closes_at' => '18:00',
            'available_days' => [1, 2, 3, 4, 5], 'min_advance_days' => 1,
            'max_duration_hours' => 4, 'requires_approval' => false,
        ]);

        $this->booking = Booking::create([
            'space_id' => $this->space->id, 'user_id' => $this->users[Profile::VOLUNTARIO]->id,
            'date' => '2026-11-10', 'start_time' => '10:00', 'end_time' => '12:00',
            'activity' => 'Aula', 'attendees' => 10, 'status' => BookingStatus::Confirmada,
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function makeUser(string $email, string $cpf, array $profiles): User
    {
        $user = User::create(['name' => $email, 'email' => $email, 'cpf' => $cpf, 'password' => 'password']);
        $user->profiles()->sync(Profile::whereIn('slug', $profiles)->pluck('id'));

        return $user;
    }

    private function tokenFor(User $user, string $profile): array
    {
        $this->app['auth']->forgetGuards();

        return ['Authorization' => 'Bearer '.$user->createToken('t', [$profile])->plainTextToken];
    }

    /** [método, uri, payload, [perfil => status esperado]] */
    private function matrix(): array
    {
        $all = [Profile::GESTOR => 200, Profile::RESPONSAVEL => 200, Profile::VOLUNTARIO => 200];
        $panel = [Profile::GESTOR => 200, Profile::RESPONSAVEL => 200, Profile::VOLUNTARIO => 403];
        $requesters = [Profile::GESTOR => 403, Profile::RESPONSAVEL => 200, Profile::VOLUNTARIO => 200];
        $space = "/api/espacos/{$this->space->id}";
        $booking = "/api/reservas/{$this->booking->id}";

        return [
            ['GET', '/api/auth/me', [], $all],
            ['GET', '/api/notificacoes', [], $all],
            ['GET', '/api/espacos', [], $all],
            ['GET', $space, [], $all],
            ['GET', "{$space}/disponibilidade?data=2026-11-10", [], $all],
            ['GET', '/api/lgpd/meus-dados', [], $all],
            ['POST', '/api/lgpd/anonimizar', [], array_map(fn () => 422, $all)],
            ['POST', '/api/espacos', [], [Profile::GESTOR => 422, Profile::VOLUNTARIO => 403]],
            ['GET', '/api/minhas-reservas', [], $requesters],
            ['POST', '/api/reservas', [], [Profile::GESTOR => 403, Profile::RESPONSAVEL => 422, Profile::VOLUNTARIO => 422]],
            ['PATCH', $booking, [], [Profile::GESTOR => 403]],
            ['DELETE', $booking, [], [Profile::GESTOR => 403]],
            ['PATCH', "{$booking}/aprovar", [], [Profile::GESTOR => 403, Profile::VOLUNTARIO => 403, Profile::RESPONSAVEL => 422]],
            ['PATCH', "{$booking}/recusar", [], [Profile::GESTOR => 403, Profile::VOLUNTARIO => 403, Profile::RESPONSAVEL => 422]],
            ['GET', '/api/reservas/recentes', [], $panel],
            ['GET', '/api/dashboard/metricas', [], $panel],
            ['GET', '/api/dashboard/agora', [], $panel],
            ['GET', '/api/relatorios/reservas', [], $panel],
            ['GET', '/api/relatorios/ocupacao', [], $panel],
            ['GET', '/api/relatorios/reservas/exportar', [], $panel],
            ['GET', '/api/relatorios/ocupacao/exportar', [], $panel],
            ['GET', '/api/usuarios', [], [Profile::GESTOR => 200, Profile::RESPONSAVEL => 403, Profile::VOLUNTARIO => 403]],
            ['POST', '/api/usuarios', [], [Profile::GESTOR => 422, Profile::RESPONSAVEL => 403, Profile::VOLUNTARIO => 403]],
        ];
    }

    public function test_every_route_requires_a_token(): void
    {
        foreach ($this->matrix() as [$method, $uri, $payload]) {
            $this->app['auth']->forgetGuards();
            $status = $this->json($method, $uri, $payload)->getStatusCode();

            $this->assertSame(401, $status, "{$method} {$uri} sem token: esperado 401, veio {$status}");
        }
    }

    public function test_every_route_follows_the_access_matrix(): void
    {
        foreach ($this->matrix() as [$method, $uri, $payload, $expected]) {
            foreach ($expected as $profile => $status) {
                $response = $this->json($method, $uri, $payload, $this->tokenFor($this->users[$profile], $profile));

                $this->assertSame(
                    $status,
                    $response->getStatusCode(),
                    "{$method} {$uri} como {$profile}: esperado {$status}, veio {$response->getStatusCode()}"
                );
            }
        }
    }

    public function test_pending_selection_token_only_works_for_choosing_a_profile(): void
    {
        $multi = $this->makeUser('multi@test.com', '00000000009', [Profile::GESTOR, Profile::VOLUNTARIO]);
        $pending = ['Authorization' => 'Bearer '.$multi->createToken('select-profile', ['select-profile'])->plainTextToken];

        foreach ($this->matrix() as [$method, $uri, $payload]) {
            if (str_starts_with($uri, '/api/auth/')) {
                continue;
            }

            $this->app['auth']->forgetGuards();
            $status = $this->json($method, $uri, $payload, $pending)->getStatusCode();

            $this->assertSame(403, $status, "{$method} {$uri} com token temporário: esperado 403, veio {$status}");
        }

        $this->app['auth']->forgetGuards();
        $this->postJson('/api/auth/select-profile', ['profile' => 'gestor'], $pending)->assertOk();
    }

    public function test_login_is_rate_limited(): void
    {
        for ($i = 0; $i < 6; $i++) {
            $this->postJson('/api/auth/login', ['login' => 'x@test.com', 'password' => 'errada'])->assertStatus(401);
        }

        $this->postJson('/api/auth/login', ['login' => 'x@test.com', 'password' => 'errada'])->assertStatus(429);
    }

    public function test_cors_only_allows_the_configured_front_end(): void
    {
        $allowed = config('cors.allowed_origins')[0];

        $this->call('OPTIONS', '/api/espacos', [], [], [], [
            'HTTP_ORIGIN' => $allowed,
            'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'GET',
            'HTTP_ACCESS_CONTROL_REQUEST_HEADERS' => 'authorization',
        ])->assertHeader('Access-Control-Allow-Origin', $allowed);

        $this->call('OPTIONS', '/api/espacos', [], [], [], [
            'HTTP_ORIGIN' => 'http://site-malicioso.test',
            'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'GET',
        ])->assertHeaderMissing('Access-Control-Allow-Origin');
    }

    public function test_sensitive_user_fields_are_never_serialized(): void
    {
        $array = $this->users[Profile::VOLUNTARIO]->toArray();

        foreach (['password', 'remember_token', 'cpf', 'phone', 'google_id'] as $field) {
            $this->assertArrayNotHasKey($field, $array);
        }
    }

    public function test_cpf_never_leaves_the_api_except_in_the_users_own_data(): void
    {
        $cpfs = array_map(fn (User $u) => $u->cpf, $this->users);

        foreach ($this->matrix() as [$method, $uri]) {
            if ($method !== 'GET' || str_contains($uri, 'exportar') || str_contains($uri, 'meus-dados')) {
                continue;
            }

            $content = $this->json($method, $uri, [], $this->tokenFor($this->users[Profile::GESTOR], Profile::GESTOR))
                ->getContent();

            foreach ($cpfs as $cpf) {
                $this->assertStringNotContainsString($cpf, $content, "{$uri} expôs um CPF");
            }
        }
    }
}