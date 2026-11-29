<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Profile extends Model
{
    public const VOLUNTARIO = 'voluntario';
    public const RESPONSAVEL = 'responsavel';
    public const GESTOR = 'gestor';
    public const FUNCIONARIO = 'funcionario';
    /** @deprecated Accounts keep this slug for backward compatibility; the product role is Profissional. */
    public const PROFISSIONAL = self::VOLUNTARIO;

    protected $fillable = ['slug', 'name', 'description'];

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withTimestamps();
    }
}
