<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

class AuditLog extends Model
{
    public $timestamps = false;

    protected $fillable = ['user_id', 'profile', 'action', 'details', 'ip'];

    protected function casts(): array
    {
        return [
            'details' => 'array',
            'created_at' => 'datetime',
        ];
    }

    /** Registra uma operação sensível feita por quem está logado. */
    public static function record(Request $request, string $action, array $details = []): self
    {
        $user = $request->user();

        $profile = collect($user?->currentAccessToken()?->abilities ?? [])
            ->first(fn ($ability) => $ability !== 'select-profile');

        return static::create([
            'user_id' => $user?->id,
            'profile' => $profile,
            'action' => $action,
            'details' => $details ?: null,
            'ip' => $request->ip(),
        ]);
    }
}