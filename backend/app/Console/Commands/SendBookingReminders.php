<?php

namespace App\Console\Commands;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Services\BookingNotifier;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

class SendBookingReminders extends Command
{
    protected $signature = 'bookings:send-reminders {--minutes=30 : Quantos minutos antes do início avisar}';

    protected $description = 'Envia o lembrete das reservas confirmadas que começam em breve (uma vez por reserva)';

    public function handle(BookingNotifier $notifier): int
    {
        $minutes = max(1, (int) $this->option('minutes'));
        $now = now();
        $limit = $now->copy()->addMinutes($minutes);

        $due = Booking::query()
            ->with(['space', 'user'])
            ->where('status', BookingStatus::Confirmada)
            ->whereNull('reminded_at')
            ->whereDate('date', '>=', $now->toDateString())
            ->whereDate('date', '<=', $limit->toDateString())
            ->get()
            ->filter(function (Booking $booking) use ($now, $limit) {
                $start = Carbon::parse($booking->date->toDateString().' '.substr((string) $booking->start_time, 0, 5));

                return $start->gt($now) && $start->lte($limit);
            });

        foreach ($due as $booking) {
            $notifier->reminder($booking);
            $booking->forceFill(['reminded_at' => now()])->save();
        }

        $this->info("{$due->count()} lembrete(s) enviado(s).");

        return self::SUCCESS;
    }
}