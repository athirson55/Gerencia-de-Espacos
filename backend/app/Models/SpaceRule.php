<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SpaceRule extends Model
{
    protected $fillable = ['space_id', 'description', 'position'];

    public function space(): BelongsTo
    {
        return $this->belongsTo(Space::class);
    }
}
