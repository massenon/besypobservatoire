<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\CategorieCasFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Catégorie d'un cas (ex. « Rejet au travail »). */
class CategorieCas extends Referentiel
{
    /** @use HasFactory<CategorieCasFactory> */
    use HasFactory;

    protected $table = 'categories_cas';

    /** @return HasMany<Cas, $this> */
    public function cas(): HasMany
    {
        return $this->hasMany(Cas::class, 'categorie_id');
    }

    public function estUtilise(): bool
    {
        return $this->cas()->withTrashed()->exists();
    }
}
