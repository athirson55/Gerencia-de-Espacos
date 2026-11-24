<?php

namespace App\Http\Resources;

use App\Enums\BookingStatus;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class BookingResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'status' => $this->status,
            'status_label' => match ($this->status) {
                BookingStatus::Pendente => 'Pendente',
                BookingStatus::Confirmada => 'Confirmada',
                BookingStatus::EmAndamento => 'Em andamento',
                BookingStatus::Recusada => 'Recusada',
                BookingStatus::Cancelada => 'Cancelada',
            },
            'date' => $this->date->toDateString(),
            'start_time' => substr((string) $this->start_time, 0, 5),
            'end_time' => substr((string) $this->end_time, 0, 5),
            'activity' => $this->activity,
            'attendees' => $this->attendees,
            'notes' => $this->notes,
            'space' => $this->whenLoaded('space', fn () => $this->space ? [
                'id' => $this->space->id,
                'name' => $this->space->name,
                'location' => $this->space->location,
            ] : null),
            'user' => $this->whenLoaded('user', fn () => [
            'id' => $this->user->id,
            'name' => $this->user->name,
            ]),
            'created_at' => $this->created_at,
        ];
    }
}