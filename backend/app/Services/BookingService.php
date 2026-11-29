<?php

namespace App\Services;

use App\Enums\BookingStatus;
use App\Exceptions\BookingConflictException;
use App\Models\Booking;
use App\Models\Space;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class BookingService
{
    public function __construct(private BookingNotifier $notifier)
    {
    }

    public function create(User $user, array $data): Booking
    {
        $booking = $this->run(function () use ($user, $data) {
            // PostgreSQL row locks work with the exclusion constraint below; SQLite has no equivalent exclusion guarantee.
            $space = $this->lockSpace((int) $data['space_id']);

            $this->assertCapacity($space, (int) $data['attendees']);
            $this->assertSpaceRules($space, $data);
            $this->assertNoConflict($space, $data);

            return Booking::create([
                'space_id' => $space->id,
                'user_id' => $user->id,
                'date' => $data['date'],
                'start_time' => $data['start_time'],
                'end_time' => $data['end_time'],
                'activity' => $data['activity'],
                'attendees' => $data['attendees'],
                'notes' => $data['notes'] ?? null,
                'status' => $space->requires_approval
                    ? BookingStatus::Pendente
                    : BookingStatus::Confirmada,
            ]);
        });

        $this->notify(function () use ($booking) {
            if ($booking->status === BookingStatus::Confirmada) {
                $this->notifier->confirmed($booking);

                return;
            }

            $this->notifier->pending($booking);
            $this->notifier->newRequest($booking);
        });

        return $booking;
    }

    /** Altera data, horário, atividade ou observações (só antes de a reserva começar). */
    public function update(Booking $booking, array $data): Booking
    {
        $before = $booking->status;

        $updated = $this->run(function () use ($booking, $data) {
            $space = $this->lockSpace((int) $booking->space_id);

            // Relê a reserva já com a trava, para não correr junto com um cancelamento
            $booking = Booking::query()->whereKey($booking->id)->lockForUpdate()->firstOrFail();

            $editable = in_array($booking->status, [BookingStatus::Pendente, BookingStatus::Confirmada], true);
            if (! $editable || $this->startsAt($booking)->lte(now())) {
                $this->fail('status', 'Esta reserva não pode mais ser alterada.');
            }

            if (array_key_exists('attendees', $data)) {
                $this->assertCapacity($space, (int) $data['attendees']);
            }

            $current = [
                'date' => $booking->date->toDateString(),
                'start_time' => substr((string) $booking->start_time, 0, 5),
                'end_time' => substr((string) $booking->end_time, 0, 5),
            ];
            $schedule = array_merge($current, Arr::only($data, ['date', 'start_time', 'end_time']));
            $scheduleChanged = $schedule !== $current;

            if ($scheduleChanged) {
                if ($this->toMinutes($schedule['end_time']) <= $this->toMinutes($schedule['start_time'])) {
                    $this->fail('end_time', 'O horário de término deve ser depois do início.');
                }

                $this->assertSpaceRules($space, $schedule);
                $this->assertNoConflict($space, $schedule, $booking->id);

                // Novo horário: o lembrete precisa ser enviado de novo
                $booking->reminded_at = null;
            }

            $booking->fill($schedule + Arr::only($data, ['activity', 'notes', 'attendees']));

            // Mudou data/horário em espaço com aprovação: precisa ser aprovada de novo
            if ($scheduleChanged && $space->requires_approval) {
                $booking->status = BookingStatus::Pendente;
            }

            $booking->save();

            return $booking;
        });

        if ($updated->status === BookingStatus::Pendente && $before !== BookingStatus::Pendente) {
            $this->notify(function () use ($updated) {
                $this->notifier->pending($updated);
                $this->notifier->newRequest($updated);
            });
        }

        return $updated;
    }

    /** Cancela (não apaga): o registro continua no histórico com status "cancelada". */
    public function cancel(Booking $booking, User $actor): Booking
    {
        $cancelled = $this->run(function () use ($booking) {
            $booking = Booking::query()->whereKey($booking->id)->lockForUpdate()->firstOrFail();

            $cancellable = in_array($booking->status, BookingStatus::blocking(), true);
            if (! $cancellable || $this->endsAt($booking)->lte(now())) {
                $this->fail('status', 'Esta reserva não pode mais ser cancelada.');
            }

            $booking->update(['status' => BookingStatus::Cancelada]);

            return $booking;
        });

        $this->notify(fn () => $this->notifier->cancelled($cancelled, $actor));

        return $cancelled;
    }

        /** O responsável aprova uma solicitação pendente (só antes de o horário começar). */
    public function approve(Booking $booking, User $reviewer): Booking
    {
        $approved = $this->run(function () use ($booking, $reviewer) {
            $booking = $this->lockPending($booking);

            if ($this->startsAt($booking)->lte(now())) {
                $this->fail('status', 'O horário desta solicitação já começou ou passou. Recuse a solicitação.');
            }

            $booking->update([
                'status' => BookingStatus::Confirmada,
                'reviewed_by' => $reviewer->id,
                'reviewed_at' => now(),
            ]);

            return $booking;
        });

        $this->notify(fn () => $this->notifier->approved($approved, $reviewer));

        return $approved;
    }

    /** O responsável recusa uma solicitação pendente: o horário volta a ficar livre. */
    public function reject(Booking $booking, User $reviewer): Booking
    {
        $rejected = $this->run(function () use ($booking, $reviewer) {
            $booking = $this->lockPending($booking);

            $booking->update([
                'status' => BookingStatus::Recusada,
                'reviewed_by' => $reviewer->id,
                'reviewed_at' => now(),
            ]);

            return $booking;
        });

        $this->notify(fn () => $this->notifier->rejected($rejected, $reviewer));

        return $rejected;
    }

    /** Relê a reserva já com a trava: se alguém analisou antes, falha em vez de analisar duas vezes. */
    private function lockPending(Booking $booking): Booking
    {
        $locked = Booking::query()->whereKey($booking->id)->lockForUpdate()->firstOrFail();

        if ($locked->status !== BookingStatus::Pendente) {
            $this->fail('status', 'Esta solicitação já foi analisada.');
        }

        return $locked;
    }

    /** Uma falha ao notificar nunca pode derrubar a reserva. */
    private function notify(callable $callback): void
    {
        rescue($callback);
    }

    private function run(callable $callback): Booking
    {
        try {
            return DB::transaction($callback);
        } catch (QueryException $e) {
            // Segunda barreira: a constraint do Postgres (23P01 = exclusion_violation)
            if (($e->errorInfo[0] ?? null) === '23P01') {
                throw new BookingConflictException();
            }

            throw $e;
        }
    }

    private function lockSpace(int $id): Space
    {
        return Space::query()->whereKey($id)->lockForUpdate()->firstOrFail();
    }

    /** Regras de funcionamento do espaço. Erros viram 422 no campo correspondente. */
    private function assertSpaceRules(Space $space, array $data): void
    {
        if (! $space->isConfigured()) {
            $this->fail('space_id', 'Este espaço ainda precisa ser configurado pela administração.');
        }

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

    /** O número de pessoas não pode passar da capacidade do espaço. */
    private function assertCapacity(Space $space, int $attendees): void
    {
        if ($space->capacity === null) {
            $this->fail('space_id', 'Este espaço ainda precisa ser configurado pela administração.');
        }

        if ($attendees > $space->capacity) {
            $this->fail('attendees', "Este espaço comporta no máximo {$space->capacity} pessoas.");
        }
    }

    /** Sobreposição: existente.início < novo.fim  E  existente.fim > novo.início */
    private function assertNoConflict(Space $space, array $data, ?int $ignoreBookingId = null): void
    {
        $conflicts = Booking::query()
            ->where('space_id', $space->id)
            ->whereDate('date', $data['date'])
            ->whereIn('status', BookingStatus::blocking())
            ->where('start_time', '<', $data['end_time'])
            ->where('end_time', '>', $data['start_time'])
            ->when($ignoreBookingId, fn ($q, $id) => $q->where('id', '!=', $id))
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

    private function startsAt(Booking $booking): CarbonImmutable
    {
        return CarbonImmutable::parse($booking->date->toDateString().' '.substr((string) $booking->start_time, 0, 5));
    }

    private function endsAt(Booking $booking): CarbonImmutable
    {
        return CarbonImmutable::parse($booking->date->toDateString().' '.substr((string) $booking->end_time, 0, 5));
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
