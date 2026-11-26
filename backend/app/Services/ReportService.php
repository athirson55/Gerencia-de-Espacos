<?php

namespace App\Services;

use App\Enums\BookingStatus;
use App\Enums\SpaceCategory;
use App\Models\Booking;
use App\Models\Space;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class ReportService
{
    public const TITLES = [
        'reservas' => 'Relatório de reservas',
        'ocupacao' => 'Relatório de ocupação dos espaços',
    ];

    public function __construct(private DashboardMetrics $metrics)
    {
    }

    /** @return array<string,string> chave => rótulo, na ordem das colunas */
    public function columns(string $type): array
    {
        return match ($type) {
            'reservas' => [
                'id' => 'ID', 'space' => 'Espaço', 'category' => 'Categoria', 'date' => 'Data',
                'start_time' => 'Início', 'end_time' => 'Término', 'hours' => 'Duração (h)',
                'activity' => 'Atividade', 'attendees' => 'Participantes', 'requester' => 'Solicitante',
                'status' => 'Status',
                'created_at' => 'Criada em',
            ],
            'ocupacao' => [
                'space' => 'Espaço', 'category' => 'Categoria', 'bookings' => 'Reservas',
                'booked_hours' => 'Horas reservadas', 'available_hours' => 'Horas disponíveis',
                'occupancy_rate' => 'Taxa de ocupação (%)',
            ],
        };
    }

    // ------------------------------------------------------------- reservas

    /** Reservas do período. responsibleId null = todos os espaços (gestor). */
    public function bookingsQuery(?int $responsibleId, array $filters, CarbonImmutable $from, CarbonImmutable $to): Builder
    {
        return Booking::query()
            ->with(['space:id,name,category', 'user:id,name'])
            ->when($responsibleId, fn ($q, $id) => $q->whereIn(
                'space_id',
                Space::withTrashed()->where('responsible_id', $id)->select('id')
            ))
            ->whereDate('date', '>=', $from->toDateString())
            ->whereDate('date', '<=', $to->toDateString())
            ->when($filters['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
            ->when($filters['space_id'] ?? null, fn ($q, $id) => $q->where('space_id', $id))
            ->orderBy('date')
            ->orderBy('start_time')
            ->orderBy('id');
    }

    /**
     * Só dados necessários: nome do solicitante, sem CPF, e-mail, telefone ou observações.
     */
    public function bookingRow(Booking $booking): array
    {
        $start = $this->toMinutes((string) $booking->start_time);
        $end = $this->toMinutes((string) $booking->end_time);

        return [
            'id' => $booking->id,
            'space' => $booking->space?->name ?? '(removido)',
            'category' => $booking->space ? $this->categoryLabel($booking->space->category) : '',
            'date' => $booking->date->toDateString(),
            'start_time' => substr((string) $booking->start_time, 0, 5),
            'end_time' => substr((string) $booking->end_time, 0, 5),
            'hours' => round(($end - $start) / 60, 2),
            'activity' => $booking->activity,
            'attendees' => $booking->attendees,
            'requester' => $booking->user?->name ?? '(removido)',
            'status' => $this->statusLabel($booking->status),
            'created_at' => $booking->created_at?->format('Y-m-d H:i'),
        ];
    }

    /** Resumo de TODAS as reservas do filtro (não só da página atual). */
    public function bookingsSummary(Builder $query): array
    {
        $rows = (clone $query)
            ->reorder()
            ->without(['space', 'user'])
            ->get(['status', 'start_time', 'end_time']);

        $byStatus = array_fill_keys(array_map(fn ($s) => $s->value, BookingStatus::cases()), 0);
        $minutes = 0;

        foreach ($rows as $row) {
            $byStatus[$row->status->value]++;

            // Cancelada e recusada não ocupam o espaço, então não contam como hora reservada
            if (in_array($row->status, BookingStatus::blocking(), true)) {
                $minutes += $this->toMinutes((string) $row->end_time) - $this->toMinutes((string) $row->start_time);
            }
        }

        return [
            'total' => $rows->count(),
            'by_status' => $byStatus,
            'booked_hours' => round($minutes / 60, 2),
        ];
    }

    // ------------------------------------------------------------- ocupação

    public function occupancyRows(?int $responsibleId, array $filters, CarbonImmutable $from, CarbonImmutable $to): array
    {
        return collect($this->metrics->spaceOccupancy($responsibleId, $from, $to))
            ->when($filters['space_id'] ?? null, fn (Collection $c, $id) => $c->filter(
                fn ($s) => $s['space']->id === (int) $id
            ))
            ->map(fn ($s) => [
                'space' => $s['space']->name,
                'category' => $this->categoryLabel($s['space']->category),
                'bookings' => $s['bookings'],
                'booked_hours' => round($s['occupied_minutes'] / 60, 2),
                'available_hours' => round($s['capacity_minutes'] / 60, 2),
                'occupancy_rate' => $s['rate'],
            ])
            ->sortByDesc('occupancy_rate')
            ->values()
            ->all();
    }

    public function occupancySummary(array $rows): array
    {
        $booked = array_sum(array_column($rows, 'booked_hours'));
        $available = array_sum(array_column($rows, 'available_hours'));

        return [
            'spaces' => count($rows),
            'booked_hours' => round($booked, 2),
            'available_hours' => round($available, 2),
            'occupancy_rate' => $available > 0 ? round($booked / $available * 100, 1) : 0.0,
        ];
    }

    // ------------------------------------------------------------------ CSV

    /** Formato brasileiro (vírgula decimal) e proteção contra "CSV injection". */
    public function csvCell(mixed $value): string
    {
        if (is_int($value)) {
            return (string) $value;
        }

        if (is_float($value)) {
            return str_replace('.', ',', (string) $value);
        }

        $text = (string) $value;

        // O Excel executa células que começam com = + - @ (ou tab/enter): neutraliza com apóstrofo
        if ($text !== '' && in_array($text[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'".$text;
        }

        return $text;
    }

    // --------------------------------------------------------------- auxiliares

    private function categoryLabel(SpaceCategory $category): string
    {
        return match ($category) {
            SpaceCategory::SalaDeAula => 'Sala de aula',
            SpaceCategory::Auditorio => 'Auditório',
            SpaceCategory::Laboratorio => 'Laboratório',
            SpaceCategory::Quadra => 'Quadra',
            SpaceCategory::Outros => 'Outros',
        };
    }

    private function statusLabel(BookingStatus $status): string
    {
        return match ($status) {
            BookingStatus::Pendente => 'Pendente',
            BookingStatus::Confirmada => 'Confirmada',
            BookingStatus::EmAndamento => 'Em andamento',
            BookingStatus::Recusada => 'Recusada',
            BookingStatus::Cancelada => 'Cancelada',
        };
    }

    private function toMinutes(string $time): int
    {
        [$h, $m] = array_map('intval', explode(':', substr($time, 0, 5)));

        return $h * 60 + $m;
    }
}