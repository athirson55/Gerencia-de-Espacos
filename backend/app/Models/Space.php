<?php

namespace App\Models;

use App\Enums\SpaceCategory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Space extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'name', 'category', 'capacity', 'location', 'description', 'photo_path',
        'responsible_id', 'opens_at', 'closes_at', 'available_days',
        'min_advance_days', 'max_duration_hours', 'requires_approval', 'is_active',
    ];

    protected function casts(): array
    {
        return [
            'category' => SpaceCategory::class,
            'available_days' => 'array',
            'requires_approval' => 'boolean',
            'is_active' => 'boolean',
            'capacity' => 'integer',
        ];
    }

    public function responsible(): BelongsTo
    {
        return $this->belongsTo(User::class, 'responsible_id');
    }

    public function amenities(): BelongsToMany
    {
        return $this->belongsToMany(Amenity::class, 'amenity_space');
    }

    public function rules(): HasMany
    {
        return $this->hasMany(SpaceRule::class)->orderBy('position');
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    public function isConfigured(): bool
    {
        return $this->category !== null
            && $this->capacity !== null
            && filled($this->location)
            && $this->responsible_id !== null
            && $this->opens_at !== null
            && $this->closes_at !== null
            && is_array($this->available_days)
            && $this->available_days !== []
            && $this->min_advance_days !== null
            && $this->max_duration_hours !== null
            && $this->requires_approval !== null;
    }
}
