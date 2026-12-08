<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Enums\TypeTexteConsentement;
use Database\Factories\TexteConsentementFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * Version d'un texte de consentement. Un texte déjà publié est immuable : on publie une nouvelle version.
 *
 * @property int $id
 * @property string $version
 * @property TypeTexteConsentement $type
 * @property string $contenu
 * @property ?Carbon $publie_le
 * @property bool $actif
 */
class TexteConsentement extends Model
{
    /** @use HasFactory<TexteConsentementFactory> */
    use HasFactory;

    protected $table = 'textes_consentement';

    protected $guarded = ['*'];

    protected static function booted(): void
    {
        static::updating(function (TexteConsentement $texte): void {
            if ($texte->getOriginal('publie_le') !== null && $texte->isDirty(['contenu', 'version', 'type'])) {
                throw new LogicException('Un texte de consentement publié est immuable : publiez une nouvelle version.');
            }
        });
    }

    protected function casts(): array
    {
        return ['type' => TypeTexteConsentement::class, 'publie_le' => 'datetime', 'actif' => 'boolean'];
    }

    /** @param Builder<TexteConsentement> $requete */
    public function scopeActifPour(Builder $requete, TypeTexteConsentement $type): void
    {
        $requete->where('type', $type->value)->where('actif', true)->latest('publie_le');
    }
}
