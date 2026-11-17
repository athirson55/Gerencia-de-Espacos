<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

class BookingNotification extends Notification
{
    public function __construct(
        public readonly string $kind,      // confirmada | pendente | cancelada | lembrete
        public readonly string $title,
        public readonly string $message,
        public readonly int $bookingId,
        public readonly int $spaceId,
    ) {
    }

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return [
            'type' => $this->kind,
            'title' => $this->title,
            'message' => $this->message,
            'booking_id' => $this->bookingId,
            'space_id' => $this->spaceId,
        ];
    }
}