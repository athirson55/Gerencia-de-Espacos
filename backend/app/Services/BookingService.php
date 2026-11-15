<?php

namespace App\Services;

use App\Enums\BookingStatus;
use App\Exceptions\BookingConflictException;
use App\Models\Booking;
use App\Models\Space;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class BookingService
{
    public function create(User $user, array $data): Booking
    {
        try {
            return DB::transaction(function () use ($user, $data) {
                // Trava a linha do espaço: pedidos simultâneos para o mesmo espaço entram em fila.
                // Todo cadastro de reserva passa por aqui, então essa trava basta para serializar.
                $space = Space::query()->whereKey($data['space_id'])->lockForUpdate()->firstOrFail();

                $this->assertSpaceRules($space, $data);
                $this->assertNoConflict($space, $data);

                return Booking::create([
                    'space_id' => $space->id,
                    'user_id' => $user->id,
                    'date' => $data['date'],
                    'start_time' => $data['start_time'],
                    'end_time' => $data['end_time'],
                    'activity' => $data['activity'],
                    'notes' => $data['notes'] ?? null,
                    'status' => $space->requires_approval
                        ? BookingStatus::Pendente
                        : BookingStatus::Confirmada,
                ]);
            });
        } catch (QueryException $e) {
            // Segunda barreira: a constraint do Postgres (23P01 = exclusion_violation)
            if (($e->errorInfo[0] ?? null) === '23P01') {
                throw new BookingConflictException();
            }

            throw $e;
        }
    }

    /** Regras de funcionamento do espaço. Erros viram 422 no campo correspondente. */
    private function assertSpaceRules(Space $space, array $data): void
    {
        $date = CarbonImmutable::createFromFormat('!Y-m-d', $data['date']);
        $today = today();
        $now = now();

        $start = $this->toMinutes($data['start_time']);
        $end = $this->toMinutes($data['end_time']);
        $opens = $this->toMinutes((string) $space->opens_at);
        $closes = $this->toMinutes((string) $space->closes_at);

        if (! $space->is_active) {
            $this->fail('space_id', 'Este espaço está inativo.');
        }

        if ($date->lt($today)) {
            $this->fail('date', 'Não é possível reservar em datas passadas.');
        }

        if ($date->lt($today->copy()->addDays($space->min_advance_days))) {
            $this->fail('date', "Este espaço exige reserva com pelo menos {$space->min_advance_days} dia(s) de antecedência.");
        }

        $days = array_map('intval', $space->available_days ?? []);
        if (! in_array($date->isoWeekday(), $days, true)) {
            $this->fail('date', 'O espaço não funciona neste dia da semana.');
        }

        if ($date->equalTo($today) && $start < $now->hour * 60 + $now->minute) {
            $this->fail('start_time', 'O horário de início já passou.');
        }

        if ($start < $opens || $end > $closes) {
            $this->fail('start_time', "O espaço funciona das {$this->format($opens)} às {$this->format($closes)}.");
        }

        if (($end - $start) > $space->max_duration_hours * 60) {
            $this->fail('end_time', "A reserva pode durar no máximo {$space->max_duration_hours} hora(s).");
        }
    }

    /** Sobreposição: existente.início < novo.fim  E  existente.fim > novo.início */
    private function assertNoConflict(Space $space, array $data): void
    {
        $conflicts = Booking::query()
            ->where('space_id', $space->id)
            ->whereDate('date', $data['date'])
            ->whereIn('status', BookingStatus::blocking())
            ->where('start_time', '<', $data['end_time'])
            ->where('end_time', '>', $data['start_time'])
            ->orderBy('start_time')
            ->get(['start_time', 'end_time', 'status']);

        if ($conflicts->isNotEmpty()) {
            throw new BookingConflictException(
                'Este horário já está reservado para o espaço escolhido.',
                $conflicts->map(fn ($b) => [
                    'start_time' => substr((string) $b->start_time, 0, 5),
                    'end_time' => substr((string) $b->end_time, 0, 5),
                    'status' => $b->status->value,
                ])->all(),
            );
        }
    }

    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => [$message]]);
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