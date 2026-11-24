<?php

namespace App\Models;

use App\Enums\BookingStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Booking extends Model
{
    protected $fillable = [
        'space_id', 'user_id', 'date', 'start_time', 'end_time',
        'activity', 'attendees', 'notes', 'status', 'reviewed_by', 'reviewed_at',
    ];

    protected function casts(): array
    {
        return [
            'date' => 'date:Y-m-d',
            'status' => BookingStatus::class,
            'attendees' => 'integer',
            'reviewed_at' => 'datetime',
        ];
    }

    /** Ativas: ocupam o horário e ainda não terminaram. */
    public function scopeActive(Builder $query): Builder
    {
        $today = today()->toDateString();
        $now = now()->format('H:i');

        return $query->whereIn('status', BookingStatus::blocking())
            ->where(function (Builder $q) use ($today, $now) {
                $q->whereDate('date', '>', $today)
                    ->orWhere(function (Builder $q) use ($today, $now) {
                        $q->whereDate('date', $today)->where('end_time', '>', $now);
                    });
            });
    }

    /** Histórico: canceladas, recusadas ou que já terminaram. */
    public function scopeHistory(Builder $query): Builder
    {
        $today = today()->toDateString();
        $now = now()->format('H:i');

        return $query->where(function (Builder $q) use ($today, $now) {
            $q->whereNotIn('status', BookingStatus::blocking())
                ->orWhereDate('date', '<', $today)
                ->orWhere(function (Builder $q) use ($today, $now) {
                    $q->whereDate('date', $today)->where('end_time', '<=', $now);
                });
        });
    }

    public function space(): BelongsTo
    {
        return $this->belongsTo(Space::class)->withTrashed();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}