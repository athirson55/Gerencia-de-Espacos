<?php

namespace App\Http\Controllers;

use App\Http\Requests\Space\AvailabilityRequest;
use App\Models\Profile;
use App\Models\Space;
use App\Services\SpaceAvailability;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SpaceAvailabilityController extends Controller
{
    /**
     * GET /api/espacos/{id}/disponibilidade?data=YYYY-MM-DD
     * Horários livres e ocupados do espaço na data, já descontadas as reservas
     * que ocupam o horário (pendente, confirmada e em andamento).
     */
    public function __invoke(AvailabilityRequest $request, Space $space, SpaceAvailability $availability): JsonResponse
    {
        $isGestor = (bool) $request->user()?->currentAccessToken()?->can(Profile::GESTOR);

        abort_if(! $space->is_active && ! $isGestor, 404, 'Espaço não encontrado.');

        $date = CarbonImmutable::createFromFormat('!Y-m-d', $request->validated('data'));

        return response()->json(['data' => $availability->forDate($space, $date)]);
    }

    /** GET /api/espacos/{space}/proxima-disponibilidade */
    public function next(Request $request, Space $space, SpaceAvailability $availability): JsonResponse
    {
        $isGestor = (bool) $request->user()?->currentAccessToken()?->can(Profile::GESTOR);

        abort_if(! $space->is_active && ! $isGestor, 404, 'Espaço não encontrado.');

        return response()->json([
            'data' => [
                'space_id' => $space->id,
                'next_available' => $availability->nextAvailable($space),
            ],
        ]);
    }
}
