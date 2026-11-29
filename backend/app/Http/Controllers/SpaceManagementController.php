<?php

namespace App\Http\Controllers;

use App\Enums\BookingStatus;
use App\Models\AuditLog;
use App\Models\Profile;
use App\Models\Space;
use App\Services\SpaceAvailability;
use App\Support\AccessPermission;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class SpaceManagementController extends Controller
{
    /** GET /api/dashboard/salas?from=YYYY-MM-DD&to=YYYY-MM-DD */
    public function cards(Request $request): JsonResponse
    {
        [$from, $to] = $this->period($request);
        $user = $request->user();
        $isGestor = (bool) $user->currentAccessToken()?->can(Profile::GESTOR);
        $spaces = Space::query()
            ->with(['amenities:id,name', 'responsible:id,name'])
            ->when(! $isGestor, fn ($query) => $query->where('responsible_id', $user->id))
            ->orderBy('name')
            ->get();

        $ids = $spaces->modelKeys();
        $today = today()->toDateString();
        $now = now();
        $periodCounts = $ids === [] ? collect() : DB::table('bookings')
            ->selectRaw('space_id, status, COUNT(*) as total')
            ->whereIn('space_id', $ids)
            ->whereDate('date', '>=', $from->toDateString())
            ->whereDate('date', '<=', $to->toDateString())
            ->groupBy('space_id', 'status')
            ->get()
            ->groupBy('space_id');
        $distinctPeople = $ids === [] ? collect() : DB::table('bookings')
            ->selectRaw('space_id, COUNT(DISTINCT user_id) as total')
            ->whereIn('space_id', $ids)
            ->whereDate('date', '>=', $from->toDateString())
            ->whereDate('date', '<=', $to->toDateString())
            ->groupBy('space_id')
            ->pluck('total', 'space_id');
        $completedCounts = $ids === [] ? collect() : DB::table('bookings')
            ->selectRaw('space_id, status, COUNT(*) as total')
            ->whereIn('space_id', $ids)
            ->whereDate('date', '>=', $from->toDateString())
            ->whereDate('date', '<=', $to->toDateString())
            ->whereIn('status', [BookingStatus::Confirmada->value, BookingStatus::EmAndamento->value])
            ->where(fn ($query) => $query->whereDate('date', '<', $today)
                ->orWhere(fn ($todayQuery) => $todayQuery->whereDate('date', $today)->where('end_time', '<=', $now->format('H:i:s'))))
            ->groupBy('space_id', 'status')->get()->groupBy('space_id');

        $cards = $spaces->map(function (Space $space) use ($periodCounts, $distinctPeople, $completedCounts, $now) {
            $group = $periodCounts->get($space->id, collect());
            $completed = $completedCounts->get($space->id, collect());
            $count = fn ($rows, $status) => (int) ($rows->firstWhere('status', $status->value)?->total ?? 0);
            $completedTotal = $completed->sum('total');
            $byStatus = collect([
                'pendente' => $count($group, BookingStatus::Pendente),
                'confirmada' => $count($group, BookingStatus::Confirmada) - $count($completed, BookingStatus::Confirmada),
                'em_andamento' => $count($group, BookingStatus::EmAndamento) - $count($completed, BookingStatus::EmAndamento),
                'concluida' => (int) $completedTotal,
                'recusada' => $count($group, BookingStatus::Recusada),
                'cancelada' => $count($group, BookingStatus::Cancelada),
            ]);
            $current = $space->bookings()
                ->whereIn('status', [BookingStatus::Confirmada, BookingStatus::EmAndamento])
                ->whereDate('date', $now->toDateString())
                ->where('start_time', '<=', $now->format('H:i:s'))
                ->where('end_time', '>', $now->format('H:i:s'))
                ->first(['id', 'attendees']);
            $next = $space->bookings()
                ->whereIn('status', [BookingStatus::Pendente, BookingStatus::Confirmada])
                ->whereDate('date', '>=', $now->toDateString())
                ->where(function ($query) use ($now) {
                    $query->whereDate('date', '>', $now->toDateString())
                        ->orWhere(fn ($today) => $today->whereDate('date', $now->toDateString())
                            ->where('start_time', '>=', $now->format('H:i:s')));
                })
                ->orderBy('date')->orderBy('start_time')
                ->first(['id', 'date', 'start_time', 'end_time', 'status']);

            $isOpenNow = $space->isConfigured()
                && in_array($now->isoWeekday(), array_map('intval', $space->available_days ?? []), true)
                && substr((string) $space->opens_at, 0, 5) <= $now->format('H:i')
                && substr((string) $space->closes_at, 0, 5) > $now->format('H:i');
            $status = ! $space->is_active ? 'inativa'
                : (! $space->isConfigured() ? 'configuracao_pendente'
                    : ($current ? 'em_uso' : ($isOpenNow ? 'livre' : 'fora_de_funcionamento')));

            return [
                'id' => $space->id,
                'name' => $space->name,
                'description' => $space->description,
                'category' => $space->category?->value,
                'photo_url' => $space->photo_path ? \Illuminate\Support\Facades\Storage::disk('public')->url($space->photo_path) : null,
                'capacity' => $space->capacity,
                'amenities' => $space->amenities->pluck('name')->values(),
                'responsible' => $space->responsible ? ['id' => $space->responsible->id, 'name' => $space->responsible->name] : null,
                'opens_at' => $space->opens_at ? substr((string) $space->opens_at, 0, 5) : null,
                'closes_at' => $space->closes_at ? substr((string) $space->closes_at, 0, 5) : null,
                'is_active' => $space->is_active,
                'is_configured' => $space->isConfigured(),
                'status' => $status,
                'reservation_count' => (int) $byStatus->sum(),
                'distinct_people' => (int) $distinctPeople->get($space->id, 0),
                'by_status' => $byStatus,
                'next_booking' => $next ? [
                    'id' => $next->id,
                    'date' => $next->date->toDateString(),
                    'start_time' => substr((string) $next->start_time, 0, 5),
                    'end_time' => substr((string) $next->end_time, 0, 5),
                    'status' => $next->status->value,
                ] : null,
                'occupancy' => [
                    'people' => (int) ($current?->attendees ?? 0),
                    'capacity' => $space->capacity,
                    'rate' => $space->capacity > 0 && $current
                        ? round(min(100, ((int) $current->attendees / $space->capacity) * 100), 1)
                        : 0,
                ],
            ];
        });

        return response()->json(['data' => $cards, 'period' => [
            'from' => $from->toDateString(), 'to' => $to->toDateString(),
        ]]);
    }

    /** GET /api/espacos/{space}/gestao — somente gestor ou responsável por esta sala. */
    public function show(Request $request, Space $space, SpaceAvailability $availability): JsonResponse
    {
        $this->authorizeRoom($request, $space);
        [$from, $to] = $this->period($request);
        $filters = $request->validate([
            'status' => ['nullable', Rule::in([...array_map(fn ($status) => $status->value, BookingStatus::cases()), 'concluida'])],
            'search' => ['nullable', 'string', 'max:100'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
            'agenda_date' => ['nullable', 'date_format:Y-m-d'],
            'agenda_from' => ['nullable', 'date_format:Y-m-d'],
            'agenda_to' => ['nullable', 'date_format:Y-m-d', Rule::when($request->filled('agenda_from'), ['after_or_equal:agenda_from'])],
        ]);
        $bookingsFrom = $filters['agenda_from'] ?? $from->toDateString();
        $bookingsTo = $filters['agenda_to'] ?? $to->toDateString();
        $bookingStart = CarbonImmutable::createFromFormat('!Y-m-d', $bookingsFrom);
        $bookingEnd = CarbonImmutable::createFromFormat('!Y-m-d', $bookingsTo);
        if ($bookingStart->gt($bookingEnd) || $bookingStart->diffInDays($bookingEnd) > 366) {
            throw ValidationException::withMessages(['agenda_to' => ['O período da agenda deve ser válido e ter no máximo 366 dias.']]);
        }

        $filterBookings = function ($query) use ($filters) {
            if (($filters['status'] ?? null) === 'concluida') {
                $query->whereIn('status', [BookingStatus::Confirmada, BookingStatus::EmAndamento])
                    ->where(fn ($ended) => $ended->whereDate('date', '<', today()->toDateString())
                        ->orWhere(fn ($todayQuery) => $todayQuery->whereDate('date', today()->toDateString())
                            ->where('end_time', '<=', now()->format('H:i:s'))));
            } elseif (($filters['status'] ?? null) === BookingStatus::Confirmada->value) {
                $query->where('status', BookingStatus::Confirmada)
                    ->where(fn ($upcoming) => $upcoming->whereDate('date', '>', today()->toDateString())
                        ->orWhere(fn ($todayQuery) => $todayQuery->whereDate('date', today()->toDateString())
                            ->where('end_time', '>', now()->format('H:i:s'))));
            } elseif (($filters['status'] ?? null) === BookingStatus::EmAndamento->value) {
                $query->where('status', BookingStatus::EmAndamento)
                    ->where(fn ($ongoing) => $ongoing->whereDate('date', '>', today()->toDateString())
                        ->orWhere(fn ($todayQuery) => $todayQuery->whereDate('date', today()->toDateString())
                            ->where('end_time', '>', now()->format('H:i:s'))));
            } elseif ($filters['status'] ?? null) {
                $query->where('status', $filters['status']);
            }

            if ($filters['search'] ?? null) {
                $query->whereHas('user', fn ($user) => $user->where('name', 'like', '%'.$filters['search'].'%'));
            }

            return $query;
        };
        $summaryQuery = $filterBookings($space->bookings()
            ->whereDate('date', '>=', $from->toDateString())
            ->whereDate('date', '<=', $to->toDateString()));
        $query = $filterBookings($space->bookings()->with(['user:id,name,phone', 'user.profiles:id,slug'])
            ->whereDate('date', '>=', $bookingsFrom)
            ->whereDate('date', '<=', $bookingsTo)
            ->orderBy('date')->orderBy('start_time')->orderBy('id'));

        $rawByStatus = (clone $summaryQuery)->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')->get()->mapWithKeys(fn ($row) => [
                ($row->status instanceof BookingStatus ? $row->status->value : $row->status) => (int) $row->total,
            ]);
        $completedQuery = clone $summaryQuery;
        if (($filters['status'] ?? null) !== 'concluida') {
            $completedQuery->whereIn('status', [BookingStatus::Confirmada, BookingStatus::EmAndamento])
                ->where(fn ($ended) => $ended->whereDate('date', '<', today()->toDateString())
                    ->orWhere(fn ($todayQuery) => $todayQuery->whereDate('date', today()->toDateString())
                        ->where('end_time', '<=', now()->format('H:i:s'))));
        }
        $completed = (int) $completedQuery->count();
        $confirmedQuery = clone $summaryQuery;
        $confirmedQuery->where('status', BookingStatus::Confirmada)
            ->where(fn ($upcoming) => $upcoming->whereDate('date', '>', today()->toDateString())
                ->orWhere(fn ($todayQuery) => $todayQuery->whereDate('date', today()->toDateString())
                    ->where('end_time', '>', now()->format('H:i:s'))));
        $ongoingQuery = clone $summaryQuery;
        $ongoingQuery->where('status', BookingStatus::EmAndamento)
            ->where(fn ($ongoing) => $ongoing->whereDate('date', '>', today()->toDateString())
                ->orWhere(fn ($todayQuery) => $todayQuery->whereDate('date', today()->toDateString())
                    ->where('end_time', '>', now()->format('H:i:s'))));
        $byStatus = collect([
            'pendente' => (int) $rawByStatus->get(BookingStatus::Pendente->value, 0),
            'confirmada' => (int) $confirmedQuery->count(),
            'em_andamento' => (int) $ongoingQuery->count(),
            'concluida' => $completed,
            'recusada' => (int) $rawByStatus->get(BookingStatus::Recusada->value, 0),
            'cancelada' => (int) $rawByStatus->get(BookingStatus::Cancelada->value, 0),
        ]);
        $summary = [
            'total' => (clone $summaryQuery)->count(),
            'distinct_people' => (int) (clone $summaryQuery)->distinct()->count('user_id'),
            'by_status' => $byStatus,
        ];

        $bookings = $query->paginate($filters['per_page'] ?? 20)->withQueryString();
        $items = $bookings->getCollection()->map(function ($booking) use ($space) {
            $completed = in_array($booking->status, [BookingStatus::Confirmada, BookingStatus::EmAndamento], true)
                && ($booking->date->toDateString() < today()->toDateString()
                    || ($booking->date->toDateString() === today()->toDateString()
                        && (string) $booking->end_time <= now()->format('H:i:s')));
            $status = $completed ? 'concluida' : $booking->status->value;
            $statusLabel = match ($status) {
                'pendente' => 'Pendente',
                'confirmada' => 'Confirmada',
                'em_andamento' => 'Em andamento',
                'concluida' => 'Concluída',
                'recusada' => 'Recusada',
                'cancelada' => 'Cancelada',
            };

            return [
                'id' => $booking->id,
                'requester' => $booking->user ? [
                    'id' => $booking->user->id,
                    'name' => $booking->user->name,
                    'phone' => $booking->user->phone,
                ] : null,
                'professional' => $booking->user?->profiles->contains('slug', Profile::VOLUNTARIO)
                    ? ['id' => $booking->user->id, 'name' => $booking->user->name]
                    : null,
                'date' => $booking->date->toDateString(),
                'start_time' => substr((string) $booking->start_time, 0, 5),
                'end_time' => substr((string) $booking->end_time, 0, 5),
                'attendees' => $booking->attendees,
                'status' => $status,
                'status_label' => $statusLabel,
            ];
        });

        AuditLog::record($request, 'space.detail.view', ['space_id' => $space->id]);

        $space->loadMissing(['amenities:id,name', 'responsible:id,name']);

        return response()->json([
            'data' => [
                'space' => [
                    'id' => $space->id,
                    'name' => $space->name,
                    'description' => $space->description,
                    'capacity' => $space->capacity,
                    'amenities' => $space->amenities->pluck('name')->values(),
                    'responsible' => $space->responsible ? ['id' => $space->responsible->id, 'name' => $space->responsible->name] : null,
                    'opens_at' => $space->opens_at ? substr((string) $space->opens_at, 0, 5) : null,
                    'closes_at' => $space->closes_at ? substr((string) $space->closes_at, 0, 5) : null,
                    'available_days' => $space->available_days,
                    'is_active' => $space->is_active,
                    'is_configured' => $space->isConfigured(),
                    'status' => ! $space->is_active ? 'inativa' : ($space->isConfigured() ? 'ativa' : 'configuracao_pendente'),
                ],
                'summary' => $summary,
                'bookings' => [
                    'data' => $items,
                    'meta' => [
                        'current_page' => $bookings->currentPage(),
                        'last_page' => $bookings->lastPage(),
                        'per_page' => $bookings->perPage(),
                        'total' => $bookings->total(),
                    ],
                ],
                'period' => ['from' => $from->toDateString(), 'to' => $to->toDateString()],
                'bookings_period' => ['from' => $bookingsFrom, 'to' => $bookingsTo],
                'filters' => ['search' => $filters['search'] ?? '', 'status' => $filters['status'] ?? ''],
                'availability' => $space->isConfigured() && $space->is_active
                    ? $availability->forDate($space, isset($filters['agenda_date'])
                        ? CarbonImmutable::createFromFormat('!Y-m-d', $filters['agenda_date'])
                        : today()->toImmutable())
                    : null,
            ],
        ]);
    }

    private function authorizeRoom(Request $request, Space $space): void
    {
        $user = $request->user();
        if ($user->currentAccessToken()?->can(Profile::GESTOR)
            || ((int) $space->responsible_id === (int) $user->id
                && ($user->currentAccessToken()?->can(Profile::RESPONSAVEL)
                    || ($user->currentAccessToken()?->can(Profile::FUNCIONARIO)
                        && $user->hasPermission(AccessPermission::BOOKINGS_PEOPLE_VIEW))))) {
            return;
        }

        abort(404, 'Espaço não encontrado.');
    }

    /** @return array{CarbonImmutable, CarbonImmutable} */
    private function period(Request $request): array
    {
        $filters = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', Rule::when($request->filled('from'), ['after_or_equal:from'])],
        ]);
        $anchor = $filters['from'] ?? $filters['to'] ?? null;
        $base = $anchor ? CarbonImmutable::createFromFormat('!Y-m-d', $anchor) : today()->toImmutable();
        $from = isset($filters['from']) ? CarbonImmutable::createFromFormat('!Y-m-d', $filters['from']) : $base->startOfMonth();
        $to = isset($filters['to']) ? CarbonImmutable::createFromFormat('!Y-m-d', $filters['to']) : $base->endOfMonth()->startOfDay();
        if ($from->diffInDays($to) > 366) {
            throw ValidationException::withMessages(['to' => ['O período pode ter no máximo 366 dias.']]);
        }

        return [$from, $to];
    }
}
