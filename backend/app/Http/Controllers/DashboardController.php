<?php

namespace App\Http\Controllers;

use App\Models\Profile;
use App\Services\DashboardMetrics;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class DashboardController extends Controller
{
    /**
     * GET /api/dashboard/metricas
     *   ?from=YYYY-MM-DD&to=YYYY-MM-DD   período (padrão: mês atual; máximo de 366 dias)
     *   ?limit=3                          quantos espaços em destaque (1 a 10)
     * Gestor: todos os espaços. Responsável: só os seus.
     */
    public function metrics(Request $request, DashboardMetrics $metrics): JsonResponse
    {
        $filters = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', Rule::when($request->filled('from'), ['after_or_equal:from'])],
            'limit' => ['nullable', 'integer', 'min:1', 'max:10'],
        ]);

        // Sem datas: mês atual. Só "from": até o fim daquele mês. Só "to": desde o início daquele mês.
        $anchor = $filters['from'] ?? $filters['to'] ?? null;
        $base = $anchor ? CarbonImmutable::createFromFormat('!Y-m-d', $anchor) : today()->toImmutable();

        $from = isset($filters['from'])
            ? CarbonImmutable::createFromFormat('!Y-m-d', $filters['from'])
            : $base->startOfMonth();
        $to = isset($filters['to'])
            ? CarbonImmutable::createFromFormat('!Y-m-d', $filters['to'])
            : $base->endOfMonth()->startOfDay();

        if ($from->diffInDays($to) > 366) {
            throw ValidationException::withMessages(['to' => ['O período pode ter no máximo 366 dias.']]);
        }

        $user = $request->user();
        $isGestor = $user->currentAccessToken()->can(Profile::GESTOR);

        return response()->json([
            'data' => $metrics->build($isGestor ? null : $user->id, $from, $to, (int) ($filters['limit'] ?? 3)),
        ]);
    }

        /**
     * GET /api/dashboard/agora
     * Acompanhamento em tempo real. Gestor: todos os espaços. Responsável: só os seus.
     */
    public function realtime(Request $request, DashboardMetrics $metrics): JsonResponse
    {
        $user = $request->user();
        $isGestor = $user->currentAccessToken()->can(Profile::GESTOR);

        return response()->json(['data' => $metrics->realtime($isGestor ? null : $user->id)]);
    }
}