<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\User;
use App\Notifications\BookingNotification;
use Illuminate\Support\Carbon;

class BookingNotifier
{
    /** Reserva confirmada: avisa quem pediu. */
    public function confirmed(Booking $booking): void
    {
        $booking->loadMissing(['space', 'user']);

        $booking->user->notify(new BookingNotification(
            'confirmada',
            'Reserva confirmada',
            "Sua reserva {$this->describe($booking)} foi confirmada.",
            $booking->id,
            $booking->space_id,
        ));
    }

    /** Reserva aguardando aprovação: avisa quem pediu. */
    public function pending(Booking $booking): void
    {
        $booking->loadMissing(['space', 'user']);

        $booking->user->notify(new BookingNotification(
            'pendente',
            'Reserva pendente',
            "Sua solicitação {$this->describe($booking)} está em análise pelo responsável.",
            $booking->id,
            $booking->space_id,
        ));
    }

        /** Nova solicitação aguardando aprovação: avisa o responsável pelo espaço. */
    public function newRequest(Booking $booking): void
    {
        $booking->loadMissing(['space.responsible', 'user']);

        $responsible = $booking->space?->responsible;

        // Quem pede e quem aprova é a mesma pessoa: não precisa avisar
        if (! $responsible || $responsible->id === $booking->user_id) {
            return;
        }

        $responsible->notify(new BookingNotification(
            'solicitacao',
            'Nova solicitação de reserva',
            "{$booking->user->name} solicitou a reserva {$this->describe($booking)}. Aguarda sua aprovação.",
            $booking->id,
            $booking->space_id,
        ));
    }

    /**
     * Reserva cancelada.
     * - Cancelada por outra pessoa (o responsável): avisa quem pediu.
     * - Cancelada por quem pediu: avisa o responsável pelo espaço.
     */
    public function cancelled(Booking $booking, User $by): void
    {
        $booking->loadMissing(['space.responsible', 'user']);
        $requester = $booking->user;

        if ($by->id !== $requester->id) {
            $requester->notify(new BookingNotification(
                'cancelada',
                'Reserva cancelada',
                "Sua reserva {$this->describe($booking)} foi cancelada pelo responsável pelo espaço.",
                $booking->id,
                $booking->space_id,
            ));

            return;
        }

        $responsible = $booking->space?->responsible;

        if ($responsible && $responsible->id !== $requester->id) {
            $responsible->notify(new BookingNotification(
                'cancelada',
                'Reserva cancelada',
                "{$requester->name} cancelou a reserva {$this->describe($booking)}.",
                $booking->id,
                $booking->space_id,
            ));
        }
    }

    /** Lembrete: a reserva começa em breve. */
    public function reminder(Booking $booking): void
    {
        $booking->loadMissing(['space', 'user']);

        $start = Carbon::parse($booking->date->toDateString().' '.substr((string) $booking->start_time, 0, 5));
        $minutes = max(1, (int) ceil(($start->timestamp - now()->timestamp) / 60));
        $label = $minutes === 1 ? '1 minuto' : "{$minutes} minutos";

        $booking->user->notify(new BookingNotification(
            'lembrete',
            'Lembrete',
            "Sua reserva {$this->describe($booking)} começa em {$label}.",
            $booking->id,
            $booking->space_id,
        ));
    }

        /** Solicitação aprovada pelo responsável: avisa quem pediu. */
    public function approved(Booking $booking, User $by): void
    {
        $booking->loadMissing(['space', 'user']);

        // O responsável reservou o próprio espaço e aprovou: não há quem avisar
        if ((int) $booking->user_id === (int) $by->id) {
            return;
        }

        $booking->user->notify(new BookingNotification(
            'confirmada',
            'Reserva confirmada',
            "Sua solicitação {$this->describe($booking)} foi aprovada pelo responsável pelo espaço.",
            $booking->id,
            $booking->space_id,
        ));
    }

    /** Solicitação recusada pelo responsável: avisa quem pediu. */
    public function rejected(Booking $booking, User $by): void
    {
        $booking->loadMissing(['space', 'user']);

        if ((int) $booking->user_id === (int) $by->id) {
            return;
        }

        $booking->user->notify(new BookingNotification(
            'recusada',
            'Solicitação recusada',
            "Sua solicitação {$this->describe($booking)} foi recusada pelo responsável pelo espaço.",
            $booking->id,
            $booking->space_id,
        ));
    }

    private function describe(Booking $booking): string
    {
        return sprintf(
            'do espaço %s (%s, %s–%s)',
            $booking->space?->name ?? 'removido',
            $booking->date->format('d/m/Y'),
            substr((string) $booking->start_time, 0, 5),
            substr((string) $booking->end_time, 0, 5),
        );
    }
}