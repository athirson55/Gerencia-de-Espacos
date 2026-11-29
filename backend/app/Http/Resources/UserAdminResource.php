<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UserAdminResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'phone' => $this->phone,
            'specialty' => $this->specialty,
            'professional_registration' => $this->professional_registration,
            // LGPD: o gestor identifica a pessoa, mas não vê o CPF inteiro
            'cpf' => $this->cpf ? '***.***.***-'.substr($this->cpf, -2) : null,
            'is_active' => $this->is_active,
            'permissions' => $this->permissions ?? [],
            'booking_count' => $this->bookings_count ?? $this->bookings()->count(),
            'last_booking_date' => $this->bookings_max_date ?? null,
            'profiles' => $this->whenLoaded(
                'profiles',
                fn () => $this->profiles->pluck('slug')->values()->all(),
                [],
            ),
            'created_at' => $this->created_at,
        ];
    }
}
