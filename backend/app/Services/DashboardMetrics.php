<?php

namespace App\Services;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Space;
use Carbon\CarbonImmutable;

class DashboardMetrics
{
    /** Turnos em minutos desde 00:00: manhã até 12h, tarde até 18h, noite depois das 18h. */
    private const SHIFTS = ['manha' => [0, 720], 'tarde' => [720, 1080], 'noite' => [1080, 1440]];

    /**
     * @param int|null $responsibleId null = todos os espaços (gestor); id = só os espaços desse responsável
     */
    public function build(?int $responsibleId, CarbonImmutable $from, CarbonImmutable $to, int $featuredLimit = 3): array
    {
        // Período anterior de mesmo tamanho, logo antes do atual
        $days = (int) $from->diffInDays($to) + 1;
        $previousTo = $from->subDay();
        $previousFrom = $previousTo->subDays($days - 1);

        $current = $this->stats($responsibleId, $from, $to);
        $previous = $this->stats($responsibleId, $previousFrom, $previousTo);

        $featured = collect($current['by_space'])
            ->filter(fn ($s) => $s['occupied'] > 0)
            ->sort(fn ($a, $b) => [$b['rate'], $b['bookings']] <=> [$a['rate'], $a['bookings']])
            ->take($featuredLimit)
            ->values()
            ->map(fn ($s) => [
                'id' => $s['space']->id,
                'name' => $s['space']->name,
                'category' => $s['space']->category->value,
                'photo_path' => $s['space']->photo_path,
                'occupancy_rate' => $s['rate'],
                'bookings' => $s['bookings'],
            ])
            ->all();

        return [
            'period' => [
                'from' => $from->toDateString(),
                'to' => $to->toDateString(),
                'previous_from' => $previousFrom->toDateString(),
                'previous_to' => $previousTo->toDateString(),
            ],
            'total_bookings' => $this->countMetric($current['total'], $previous['total']),
            'occupancy_rate' => [
                'value' => $current['rate'],
                'previous' => $previous['rate'],
                'change_points' => round($current['rate'] - $previous['rate'], 1),
            ],
            'pending_requests' => $this->countMetric($current['pending'], $previous['pending']),
            'occupancy_by_shift' => $current['shifts'],
            'featured_spaces' => $featured,

                        // Todos os espaços ativos do escopo, com o total do período (gráfico "por espaço")
            'spaces' => collect($current['by_space'])
                ->map(fn ($s) => [
                    'id' => $s['space']->id,
                    'name' => $s['space']->name,
                    'capacity' => $s['space']->capacity,
                    'bookings' => $s['bookings'],
                    'occupancy_rate' => $s['rate'],
                ])
                ->values()
                ->all(),
        ];
    }

    /**
     * Acompanhamento em tempo real: quantas pessoas estão previstas em cada espaço agora.
     * Em uso = reserva confirmada (ou em andamento) de hoje, que já começou e ainda não terminou.
     * Reserva pendente ainda não foi aprovada e não conta como ocupação.
     *
     * @param int|null $responsibleId null = todos os espaços (gestor); id = só os espaços desse responsável
     */
    public function realtime(?int $responsibleId): array
    {
        $now = now()->toImmutable();
        $today = $now->toDateString();
        $time = $now->format('H:i');

        $spaces = Space::query()
            ->where('is_active', true)
            ->when($responsibleId, fn ($q, $id) => $q->where('responsible_id', $id))
            ->orderBy('name')
            ->get();

        $ids = $spaces->pluck('id');

        $inProgress = Booking::query()
            ->whereIn('space_id', $ids)
            ->whereIn('status', [BookingStatus::Confirmada, BookingStatus::EmAndamento])
            ->whereDate('date', $today)
            ->where('start_time', '<=', $time)
            ->where('end_time', '>', $time)
            ->get()
            ->keyBy('space_id');

        // Próxima reserva confirmada de cada espaço (nos próximos 60 dias)
        $upcoming = Booking::query()
            ->whereIn('space_id', $ids)
            ->where('status', BookingStatus::Confirmada)
            ->whereDate('date', '<=', $now->addDays(60)->toDateString())
            ->where(function ($q) use ($today, $time) {
                $q->whereDate('date', '>', $today)
                    ->orWhere(function ($q) use ($today, $time) {
                        $q->whereDate('date', $today)->where('start_time', '>', $time);
                    });
            })
            ->orderBy('date')
            ->orderBy('start_time')
            ->get()
            ->unique('space_id')
            ->keyBy('space_id');

        $pending = Booking::query()
            ->whereIn('space_id', $ids)
            ->where('status', BookingStatus::Pendente)
            ->whereDate('date', '>=', $today)
            ->count();

        $rows = $spaces->map(function (Space $space) use ($inProgress, $upcoming) {
            $current = $inProgress->get($space->id);
            $next = $upcoming->get($space->id);
            $people = (int) ($current?->attendees ?? 0);

            return [
                'id' => $space->id,
                'name' => $space->name,
                'category' => $space->category->value,
                'capacity' => $space->capacity,
                'in_use' => $current !== null,
                'people_now' => $people,
                'occupancy_rate' => $this->rate($people, $space->capacity),
                'current' => $current ? $this->slot($current) : null,
                'next' => $next ? $this->slot($next) : null,
            ];
        })->values();

        $people = (int) $rows->sum('people_now');
        $capacity = (int) $rows->sum('capacity');

        return [
            'as_of' => $now->toIso8601String(),
            'people_now' => $people,
            'capacity_total' => $capacity,
            'occupancy_rate' => $this->rate($people, $capacity),
            'spaces_total' => $rows->count(),
            'spaces_in_use' => $rows->where('in_use', true)->count(),
            'pending_requests' => $pending,
            'spaces' => $rows->all(),
        ];
    }

    private function slot(Booking $booking): array
    {
        return [
            'booking_id' => $booking->id,
            'date' => $booking->date->toDateString(),
            'start_time' => substr((string) $booking->start_time, 0, 5),
            'end_time' => substr((string) $booking->end_time, 0, 5),
            'activity' => $booking->activity,
            'attendees' => $booking->attendees,
        ];
    }

        /** Ocupação de cada espaço ativo no período (usado pelos relatórios). */
    public function spaceOccupancy(?int $responsibleId, CarbonImmutable $from, CarbonImmutable $to): array
    {
        return collect($this->stats($responsibleId, $from, $to)['by_space'])
            ->map(fn ($s) => [
                'space' => $s['space'],
                'bookings' => $s['bookings'],
                'occupied_minutes' => $s['occupied'],
                'capacity_minutes' => $s['capacity'],
                'rate' => $s['rate'],
            ])
            ->values()
            ->all();
    }

    private function stats(?int $responsibleId, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $scoped = fn ($query) => $responsibleId === null
            ? $query
            : $query->where('responsible_id', $responsibleId);

        // Reservas: de todos os espaços do escopo (inclusive removidos depois)
        $spaceIds = $scoped(Space::withTrashed())->pluck('id');

        // Capacidade: só espaços ativos
        $spaces = $scoped(Space::query()->where('is_active', true))->get();

        $bookings = Booking::query()
            ->whereIn('space_id', $spaceIds)
            ->whereDate('date', '>=', $from->toDateString())
            ->whereDate('date', '<=', $to->toDateString())
            ->get(['space_id', 'start_time', 'end_time', 'status']);

        // Cancelada e recusada não contam; pendente, confirmada e em andamento sim
        $live = $bookings->filter(fn (Booking $b) => in_array($b->status, BookingStatus::blocking(), true));
        $pending = $bookings->filter(fn (Booking $b) => $b->status === BookingStatus::Pendente)->count();

        // Quantas vezes cada dia da semana aparece no período
        $weekdays = $this->weekdayCounts($from, $to);

        // Minutos disponíveis por espaço e por turno
        $capacity = [];
        foreach ($spaces as $space) {
            $opens = $this->toMinutes((string) $space->opens_at);
            $closes = $this->toMinutes((string) $space->closes_at);
            $openDays = collect($space->available_days ?? [])->sum(fn ($d) => $weekdays[(int) $d] ?? 0);

            foreach (self::SHIFTS as $shift => [$start, $end]) {
                $capacity[$space->id][$shift] = $this->overlap($opens, $closes, $start, $end) * $openDays;
            }
        }

        // Minutos reservados por espaço e por turno
        $occupied = [];
        $counts = [];
        foreach ($live as $booking) {
            if (! isset($capacity[$booking->space_id])) {
                continue; // espaço inativo ou removido: fora da taxa de ocupação
            }

            $start = $this->toMinutes((string) $booking->start_time);
            $end = $this->toMinutes((string) $booking->end_time);
            $counts[$booking->space_id] = ($counts[$booking->space_id] ?? 0) + 1;

            foreach (self::SHIFTS as $shift => [$shiftStart, $shiftEnd]) {
                $occupied[$booking->space_id][$shift] =
                    ($occupied[$booking->space_id][$shift] ?? 0) + $this->overlap($start, $end, $shiftStart, $shiftEnd);
            }
        }

        $shiftRates = [];
        $totalCapacity = 0;
        $totalOccupied = 0;
        foreach (array_keys(self::SHIFTS) as $shift) {
            $cap = array_sum(array_column($capacity, $shift));
            $occ = array_sum(array_column($occupied, $shift));

            $shiftRates[$shift] = $this->rate($occ, $cap);
            $totalCapacity += $cap;
            $totalOccupied += $occ;
        }

        $bySpace = [];
        foreach ($spaces as $space) {
            $cap = array_sum($capacity[$space->id]);
            $occ = array_sum($occupied[$space->id] ?? []);

            $bySpace[$space->id] = [
                'space' => $space,
                'rate' => $this->rate($occ, $cap),
                'occupied' => $occ,
                'capacity' => $cap,
                'bookings' => $counts[$space->id] ?? 0,
            ];
        }

        return [
            'total' => $live->count(),
            'pending' => $pending,
            'rate' => $this->rate($totalOccupied, $totalCapacity),
            'shifts' => $shiftRates,
            'by_space' => $bySpace,
        ];
    }

    private function countMetric(int $value, int $previous): array
    {
        return [
            'value' => $value,
            'previous' => $previous,
            'change_percent' => $previous > 0 ? round(($value - $previous) / $previous * 100, 1) : null,
        ];
    }

    private function rate(int|float $occupied, int|float $capacity): float
    {
        return $capacity > 0 ? round(min(100, $occupied / $capacity * 100), 1) : 0.0;
    }

    /** @return array<int,int> contagem de cada dia ISO da semana (1=Seg ... 7=Dom) dentro do período */
    private function weekdayCounts(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $counts = array_fill(1, 7, 0);

        for ($day = $from; $day->lte($to); $day = $day->addDay()) {
            $counts[$day->isoWeekday()]++;
        }

        return $counts;
    }

    private function overlap(int $aStart, int $aEnd, int $bStart, int $bEnd): int
    {
        return max(0, min($aEnd, $bEnd) - max($aStart, $bStart));
    }

    private function toMinutes(string $time): int
    {
        [$h, $m] = array_map('intval', explode(':', substr($time, 0, 5)));

        return $h * 60 + $m;
    }
}