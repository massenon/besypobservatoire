<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Exceptions\ReferentielUtilise;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Base des référentiels administrables (catégories, types de violence, types de service) : unicité du libellé,
 * slug stable, désactivation plutôt que suppression, suppression refusée si l'élément est utilisé (RG-010, RG-011).
 *
 * @property int $id
 * @property string $libelle
 * @property string $slug
 * @property ?string $description
 * @property ?string $couleur
 * @property int $ordre
 * @property bool $actif
 * @property ?int $legacy_id
 * @property ?Carbon $created_at
 */
#[Fillable(['libelle', 'description', 'couleur', 'ordre', 'actif'])]
abstract class Referentiel extends Model
{
    protected static function booted(): void
    {
        static::creating(function (Referentiel $element): void {
            $element->slug ??= Str::slug($element->libelle);
        });

        static::deleting(function (Referentiel $element): void {
            if ($element->estUtilise()) {
                throw new ReferentielUtilise;
            }
        });
    }

    protected function casts(): array
    {
        return ['actif' => 'boolean', 'ordre' => 'integer'];
    }

    abstract public function estUtilise(): bool;

    /** @param Builder<static> $requete */
    public function scopeActifs(Builder $requete): void
    {
        $requete->where('actif', true)->orderBy('ordre')->orderBy('libelle');
    }
}
