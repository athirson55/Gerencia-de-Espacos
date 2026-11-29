<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Http\Request;

class AuditLog extends Model
{
    public $timestamps = false;

    protected $fillable = ['user_id', 'profile', 'action', 'details', 'ip'];

    /** Ações registradas e o texto mostrado na tela de Histórico. */
    public const LABELS = [
        'booking.create' => 'Reserva solicitada',
        'booking.update' => 'Reserva alterada',
        'booking.cancel' => 'Reserva cancelada',
        'booking.approve' => 'Reserva aprovada',
        'booking.reject' => 'Reserva recusada',
        'user.create' => 'Usuário cadastrado',
        'user.update' => 'Usuário alterado',
        'report.export' => 'Relatório exportado',
        'space.detail.view' => 'Detalhes de espaço consultados',
        'professional.history.view' => 'Histórico de locações consultado',
        'lgpd.export' => 'Dados pessoais exportados',
        'lgpd.anonymize' => 'Dados pessoais anonimizados',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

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
