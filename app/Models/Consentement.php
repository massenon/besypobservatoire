<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Enums\MoyenRecueil;
use App\Domain\Enums\SourceConsentement;
use Database\Factories\ConsentementFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * Consentement versionné d'une victime. Append-only : un retrait est une nouvelle ligne `accorde = false` (RG-015).
 *
 * @property int $id
 * @property int $victime_id
 * @property int $texte_id
 * @property bool $accorde
 * @property bool $partage_autorise
 * @property bool $donnees_sensibles_autorise
 * @property MoyenRecueil $moyen_recueil
 * @property SourceConsentement $source
 * @property ?int $recueilli_par_id
 * @property Carbon $recueilli_le
 * @property-read Victime $victime
 * @property-read TexteConsentement $texte
 */
class Consentement extends Model
{
    /** @use HasFactory<ConsentementFactory> */
    use HasFactory;

    public const UPDATED_AT = null;

    protected $table = 'consentements';

    protected $guarded = ['*'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Un consentement est en ajout seul : enregistrez une nouvelle ligne.'));
    }

    protected function casts(): array
    {
        return [
            'accorde' => 'boolean',
            'partage_autorise' => 'boolean',
            'donnees_sensibles_autorise' => 'boolean',
            'moyen_recueil' => MoyenRecueil::class,
            'source' => SourceConsentement::class,
            'recueilli_le' => 'datetime',
        ];
    }

    /** @return BelongsTo<Victime, $this> */
    public function victime(): BelongsTo
    {
        return $this->belongsTo(Victime::class);
    }

    /** @return BelongsTo<TexteConsentement, $this> */
    public function texte(): BelongsTo
    {
        return $this->belongsTo(TexteConsentement::class, 'texte_id');
    }

    /** @return BelongsTo<User, $this> */
    public function recueilliPar(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recueilli_par_id');
    }
}
