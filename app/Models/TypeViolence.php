<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\TypeViolenceFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Type de violence d'un cas (morale, physique, sexuelle, verbale…). */
class TypeViolence extends Referentiel
{
    /** @use HasFactory<TypeViolenceFactory> */
    use HasFactory;

    protected $table = 'types_violence';

    /** @return HasMany<Cas, $this> */
    public function cas(): HasMany
    {
        return $this->hasMany(Cas::class, 'type_violence_id');
    }

    public function estUtilise(): bool
    {
        return $this->cas()->withTrashed()->exists();
    }
}
