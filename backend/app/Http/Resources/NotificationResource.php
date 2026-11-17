<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class NotificationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->data['type'] ?? null,        // confirmada | pendente | cancelada | lembrete
            'title' => $this->data['title'] ?? null,
            'message' => $this->data['message'] ?? null,
            'booking_id' => $this->data['booking_id'] ?? null,
            'space_id' => $this->data['space_id'] ?? null,
            'read' => $this->read_at !== null,
            'read_at' => $this->read_at,
            'created_at' => $this->created_at,
        ];
    }
}