<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

class SpaceResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'category' => $this->category,          // enum -> "sala_de_aula", "auditorio"...
            'capacity' => $this->capacity,
            'location' => $this->location,
            'description' => $this->description,
            'photo_url' => $this->photo_path
                ? Storage::disk('public')->url($this->photo_path)
                : null,

            // Recursos: Wi-Fi, Projetor, Ar-condicionado...
            'amenities' => AmenityResource::collection($this->whenLoaded('amenities')),

            // Regras de funcionamento (usadas na validação das reservas)
            'opens_at' => $this->opens_at ? substr((string) $this->opens_at, 0, 5) : null,
            'closes_at' => $this->closes_at ? substr((string) $this->closes_at, 0, 5) : null,
            'available_days' => $this->available_days,   // ISO: 1=Seg ... 7=Dom
            'min_advance_days' => $this->min_advance_days,
            'max_duration_hours' => $this->max_duration_hours,
            'requires_approval' => $this->requires_approval,
            'is_active' => $this->is_active,
            'is_configured' => $this->isConfigured(),

            'responsible' => $this->whenLoaded('responsible', fn () => $this->responsible ? [
                'id' => $this->responsible->id,
                'name' => $this->responsible->name,
            ] : null),
            // "Regras de Uso" da tela de detalhes
            'rules' => $this->whenLoaded('rules', fn () => $this->rules->pluck('description')->values()),
        ];
    }
}
