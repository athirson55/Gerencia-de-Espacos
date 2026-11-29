<?php

namespace App\Http\Controllers;

use App\Enums\BookingStatus;
use App\Enums\SpaceCategory;
use App\Http\Requests\Space\StoreSpaceRequest;
use App\Http\Requests\Space\UpdateSpaceRequest;
use App\Http\Resources\SpaceResource;
use App\Models\Profile;
use App\Models\Space;
use App\Support\AccessPermission;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class SpaceController extends Controller
{
    private const RELATIONS = ['amenities', 'responsible:id,name', 'rules'];

    /**
     * GET /api/espacos
     * Lista espaços com capacidade e recursos (Wi-Fi, Projetor, Ar-condicionado...).
     *
     * Filtros opcionais:
     *   ?search=sala            (nome ou localização)
     *   ?category=auditorio     (sala_de_aula|auditorio|laboratorio|quadra|outros)
     *   ?min_capacity=30
     *   ?amenities[]=Wi-Fi&amenities[]=Projetor   (o espaço precisa ter todos)
     *   ?per_page=15
     */
    public function index(Request $request)
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'category' => ['nullable', Rule::enum(SpaceCategory::class)],
            'min_capacity' => ['nullable', 'integer', 'min:1'],
            'amenities' => ['nullable', 'array'],
            'amenities.*' => ['string', 'max:100'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $query = Space::query()->with(self::RELATIONS)->orderBy('name');

        if (! $this->isGestor($request)) {
            $query->where('is_active', true);
            if ($request->user()?->currentAccessToken()?->can(Profile::FUNCIONARIO)) {
                $query->where('responsible_id', $request->user()->id);
            }
        }

        $query
            ->when($filters['search'] ?? null, fn ($q, $s) => $q->where(
                fn ($w) => $w
                ->whereRaw('lower(name) like ?', [mb_strtolower("%{$s}%")])
                ->orWhereRaw('lower(location) like ?', [mb_strtolower("%{$s}%")])
        ))
            ->when($filters['category'] ?? null, fn ($q, $c) => $q->where('category', $c))
            ->when($filters['min_capacity'] ?? null, fn ($q, $n) => $q->where('capacity', '>=', $n));

        foreach ($filters['amenities'] ?? [] as $name) {
            $query->whereHas('amenities', fn ($q) => $q->where('name', $name));
        }

        return SpaceResource::collection(
            $query->paginate($filters['per_page'] ?? 15)->withQueryString()
        );
    }

    /** GET /api/espacos/{id} */
    public function show(Request $request, Space $space): SpaceResource
    {
        abort_if(! $space->is_active && ! $this->isGestor($request), 404, 'Espaço não encontrado.');
        if ($request->user()?->currentAccessToken()?->can(Profile::FUNCIONARIO)) {
            abort_if((int) $space->responsible_id !== (int) $request->user()->id
                || (! $request->user()->hasPermission(AccessPermission::SPACES_VIEW) && ! $request->user()->hasPermission(AccessPermission::SPACES_MANAGE)), 404, 'Espaço não encontrado.');
        }

        return new SpaceResource($space->load(self::RELATIONS));
    }

    /** POST /api/espacos  (gestor) */
    public function store(StoreSpaceRequest $request): JsonResponse
    {
        $data = $request->validated();

        $space = DB::transaction(function () use ($data) {
            $space = Space::create(collect($data)->except(['amenities', 'rules'])->all());
            $this->syncRelations($space, $data);

            return $space;
        });

        return (new SpaceResource($space->load(self::RELATIONS)))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    /** PUT|PATCH /api/espacos/{id}  (gestor) */
    public function update(UpdateSpaceRequest $request, Space $space): SpaceResource
    {
        $data = $request->validated();

        DB::transaction(function () use ($space, $data) {
            $space->update(collect($data)->except(['amenities', 'rules'])->all());
            $this->syncRelations($space, $data);

            if ($space->is_active && ! $space->isConfigured()) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'is_active' => ['Configure os dados obrigatórios do espaço antes de ativá-lo.'],
                ]);
            }
        });

        return new SpaceResource($space->fresh(self::RELATIONS));
    }

    /** DELETE /api/espacos/{id}  (gestor) — soft delete */
    public function destroy(Space $space): JsonResponse
    {
        $hasUpcomingBookings = $space->bookings()
            ->whereIn('status', BookingStatus::blocking())
            ->whereDate('date', '>=', today())
            ->exists();

        if ($hasUpcomingBookings) {
            return response()->json([
                'message' => 'Este espaço possui reservas futuras. Cancele-as ou desative o espaço em vez de excluí-lo.',
            ], 409);
        }

        $space->delete();

        return response()->json(null, Response::HTTP_NO_CONTENT);
    }

    /** Só atualiza recursos/regras se vierem na requisição. */
    private function syncRelations(Space $space, array $data): void
    {
        if (array_key_exists('amenities', $data)) {
            $space->amenities()->sync($data['amenities']);
        }

        if (array_key_exists('rules', $data)) {
            $space->rules()->delete();
            $space->rules()->createMany(
                collect($data['rules'])
                    ->values()
                    ->map(fn ($description, $i) => ['description' => $description, 'position' => $i + 1])
                    ->all()
            );
        }
    }

    private function isGestor(Request $request): bool
    {
        return (bool) $request->user()?->currentAccessToken()?->can(Profile::GESTOR);
    }
}
