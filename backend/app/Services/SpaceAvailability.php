<?php

namespace App\Services;

use App\Enums\BookingStatus;
use App\Models\Space;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Calcula a disponibilidade de um espaço em uma data:
 * regras de funcionamento + reservas que ocupam o horário (pendente, confirmada, em andamento).
 */
class SpaceAvailability
{
    /** Retorna a primeira faixa livre nos próximos 365 dias, sem inventar uma grade de horários. */
    public function nextAvailable(Space $space): ?array
    {
        if (! $space->is_active || ! $space->isConfigured()) {
            return null;
        }

        $from = CarbonImmutable::today()->addDays($space->min_advance_days);
        $to = $from->addDays(364);
        $opens = $this->toMinutes((string) $space->opens_at);
        $closes = $this->toMinutes((string) $space->closes_at);
        $days = array_map('intval', $space->available_days);

        $bookingsByDate = $space->bookings()
            ->whereDate('date', '>=', $from->toDateString())
            ->whereDate('date', '<=', $to->toDateString())
            ->whereIn('status', BookingStatus::blocking())
            ->orderBy('date')
            ->orderBy('start_time')
            ->get(['date', 'start_time', 'end_time'])
            ->groupBy(fn ($booking) => $booking->date->toDateString());

        for ($date = $from; $date->lte($to); $date = $date->addDay()) {
            if (! in_array($date->isoWeekday(), $days, true)) {
                continue;
            }

            $cursor = $opens;
            if ($date->isToday()) {
                $now = now();
                $cursor = max($cursor, $now->hour * 60 + $now->minute + ($now->second > 0 ? 1 : 0));
            }

            foreach ($bookingsByDate->get($date->toDateString(), collect()) as $booking) {
                $start = $this->toMinutes((string) $booking->start_time);
                $end = $this->toMinutes((string) $booking->end_time);

                if ($start > $cursor && $cursor < $closes) {
                    return [
                        'date' => $date->toDateString(),
                        'start_time' => $this->format($cursor),
                        'end_time' => $this->format(min($start, $closes)),
                    ];
                }

                $cursor = max($cursor, $end);
            }

            if ($cursor < $closes) {
                return [
                    'date' => $date->toDateString(),
                    'start_time' => $this->format($cursor),
                    'end_time' => $this->format($closes),
                ];
            }
        }

        return null;
    }

    public function forDate(Space $space, CarbonInterface $date): array
    {
        $date = $date->copy()->startOfDay();
        $today = today();

        $opens = $space->opens_at ? $this->toMinutes((string) $space->opens_at) : null;
        $closes = $space->closes_at ? $this->toMinutes((string) $space->closes_at) : null;

        $result = [
            'space_id' => $space->id,
            'space_name' => $space->name,
            'date' => $date->toDateString(),
            'weekday' => $date->isoWeekday(),            // ISO: 1=Seg ... 7=Dom
            'available' => false,
            'reason' => null,
            'message' => null,
            'opens_at' => $opens === null ? null : $this->format($opens),
            'closes_at' => $closes === null ? null : $this->format($closes),
            'max_duration_hours' => $space->max_duration_hours,
            'min_advance_days' => $space->min_advance_days,
            'requires_approval' => $space->requires_approval,
            'occupied' => [],
            'free_slots' => [],
        ];

        if (! $space->is_active) {
            return $this->closed($result, 'espaco_inativo', 'Este espaço está inativo.');
        }

        if (! $space->isConfigured() || $opens === null || $closes === null) {
            return $this->closed($result, 'configuracao_pendente', 'Este espaço ainda precisa ser configurado pela administração.');
        }

        if ($date->lt($today)) {
            return $this->closed($result, 'data_passada', 'Não é possível reservar em datas passadas.');
        }

        if ($date->lt($today->copy()->addDays($space->min_advance_days))) {
            return $this->closed($result, 'antecedencia_minima',
                "Este espaço exige reserva com pelo menos {$space->min_advance_days} dia(s) de antecedência.");
        }

        $days = array_map('intval', $space->available_days ?? []);
        if (! in_array($date->isoWeekday(), $days, true)) {
            return $this->closed($result, 'dia_indisponivel', 'O espaço não funciona neste dia da semana.');
        }

        $bookings = $space->bookings()
            ->whereDate('date', $date->toDateString())
            ->whereIn('status', BookingStatus::blocking())
            ->orderBy('start_time')
            ->get(['start_time', 'end_time', 'status']);

        $busy = [];
        foreach ($bookings as $booking) {
            $start = $this->toMinutes((string) $booking->start_time);
            $end = $this->toMinutes((string) $booking->end_time);
            $busy[] = [$start, $end];

            $result['occupied'][] = [
                'start_time' => $this->format($start),
                'end_time' => $this->format($end),
                'status' => $booking->status->value,
            ];
        }

        // Hoje: o que já passou do relógio não está livre
        $cursor = $opens;
        if ($date->equalTo($today)) {
            $now = now();
            $cursor = max($cursor, $now->hour * 60 + $now->minute + ($now->second > 0 ? 1 : 0));
        }

        $free = [];
        foreach ($busy as [$start, $end]) {          // já ordenado por início; sobreposições são absorvidas pelo max()
            if ($cursor >= $closes) {
                break;
            }
            if ($start > $cursor) {
                $free[] = [$cursor, min($start, $closes)];
            }
            $cursor = max($cursor, $end);
        }
        if ($cursor < $closes) {
            $free[] = [$cursor, $closes];
        }

        $result['free_slots'] = array_map(
            fn ($slot) => ['start_time' => $this->format($slot[0]), 'end_time' => $this->format($slot[1])],
            $free
        );

        if ($free === []) {
            $result['reason'] = 'sem_horarios_livres';
            $result['message'] = 'Não há horários livres nesta data.';

            return $result;
        }

        $result['available'] = true;

        return $result;
    }

    private function closed(array $result, string $reason, string $message): array
    {
        return [...$result, 'available' => false, 'reason' => $reason, 'message' => $message];
    }

    private function toMinutes(string $time): int
    {
        [$h, $m] = array_map('intval', explode(':', substr($time, 0, 5)));

        return $h * 60 + $m;
    }

    private function format(int $minutes): string
    {
        return sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60);
    }
}
