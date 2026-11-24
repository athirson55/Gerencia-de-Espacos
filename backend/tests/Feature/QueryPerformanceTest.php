<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Enums\SpaceCategory;
use App\Models\Amenity;
use App\Models\Booking;
use App\Models\Profile;
use App\Models\Space;
use App\Models\User;
use App\Notifications\BookingNotification;
use Database\Seeders\AmenitySeeder;
use Database\Seeders\ProfileSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class QueryPerformanceTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;
    private User $volunteer;
    private User $gestor;
    private int $counter = 0;

    protected function setUp(): void
    {
        parent::setUp();

        // Segunda-feira, 09/11/2026, 10:30
        Carbon::setTestNow('2026-11-09 10:30:00');

        $this->seed([ProfileSeeder::class, AmenitySeeder::class]);
        $this->owner = $this->makeUser('owner@test.com', '00000000001', Profile::RESPONSAVEL);
        $this->volunteer = $this->makeUser('vol@test.com', '00000000002', Profile::VOLUNTARIO);
        $this->gestor = $this->makeUser('gestor@test.com', '00000000003', Profile::GESTOR);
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

    /** Cada rodada cria espaços novos (com equipamentos e regras), uma reserva em cada e uma notificação. */
    private function grow(int $times): void
    {
        for ($i = 0; $i < $times; $i++) {
            $n = ++$this->counter;

            $space = Space::create([
                'name' => "Sala {$n}", 'category' => SpaceCategory::SalaDeAula, 'capacity' => 30,
                'location' => 'Bloco A', 'responsible_id' => $this->owner->id,
                'opens_at' => '08:00', 'closes_at' => '18:00',
                'available_days' => [1, 2, 3, 4, 5], 'min_advance_days' => 1,
                'max_duration_hours' => 4, 'requires_approval' => false,
            ]);
            $space->amenities()->sync(Amenity::whereIn('name', ['Projetor', 'Wi-Fi'])->pluck('id'));
            $space->rules()->create(['description' => 'Regra', 'position' => 1]);

            Booking::create([
                'space_id' => $space->id, 'user_id' => $this->volunteer->id,
                'date' => '2026-11-'.str_pad((string) (10 + ($n % 15)), 2, '0', STR_PAD_LEFT),
                'start_time' => '10:00', 'end_time' => '12:00', 'activity' => 'Aula', 'attendees' => 10,
                'status' => BookingStatus::Confirmada,
            ]);

            $this->volunteer->notifications()->create([
                'id' => (string) Str::uuid(),
                'type' => BookingNotification::class,
                'data' => ['type' => 'confirmada', 'title' => "Aviso {$n}", 'message' => 'm', 'booking_id' => 1, 'space_id' => 1],
                'read_at' => null,
            ]);
        }
    }

    private function queryCount(string $uri, User $user, string $profile): int
    {
        $this->app['auth']->forgetGuards();
        $headers = ['Authorization' => 'Bearer '.$user->createToken('t', [$profile])->plainTextToken];

        DB::flushQueryLog();
        DB::enableQueryLog();

        $this->getJson($uri, $headers)->assertOk();

        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    }

    public function test_list_endpoints_do_not_run_extra_queries_per_row(): void
    {
        $endpoints = [
            ['/api/minhas-reservas', $this->volunteer, Profile::VOLUNTARIO],
            ['/api/minhas-reservas?status=ativas', $this->volunteer, Profile::VOLUNTARIO],
            ['/api/notificacoes', $this->volunteer, Profile::VOLUNTARIO],
            ['/api/espacos', $this->volunteer, Profile::VOLUNTARIO],
            ['/api/reservas/recentes', $this->gestor, Profile::GESTOR],
            ['/api/dashboard/metricas', $this->gestor, Profile::GESTOR],
            ['/api/dashboard/agora', $this->gestor, Profile::GESTOR],
            ['/api/relatorios/reservas?from=2026-11-01&to=2026-11-30', $this->gestor, Profile::GESTOR],
            ['/api/relatorios/ocupacao?from=2026-11-01&to=2026-11-30', $this->gestor, Profile::GESTOR],
        ];

        $this->grow(3);
        $small = array_map(fn ($e) => $this->queryCount(...$e), $endpoints);

        $this->grow(10);
        $large = array_map(fn ($e) => $this->queryCount(...$e), $endpoints);

        foreach ($endpoints as $i => [$uri]) {
            $this->assertSame(
                $small[$i],
                $large[$i],
                "{$uri}: o número de queries cresceu com o volume de dados ({$small[$i]} para {$large[$i]}). Provável N+1: falta um with() na consulta."
            );
        }
    }
}