<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Enums\StatutCas;
use App\Models\Concerns\AUnUlid;
use Database\Factories\SuiviCasFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * Suivi d'un cas : ajout seul, un pair ne modifie ni ne supprime un suivi (correction = nouveau suivi qui rectifie).
 *
 * @property int $id
 * @property string $ulid
 * @property int $cas_id
 * @property ?int $auteur_id
 * @property Carbon $date_suivi
 * @property ?string $qualification
 * @property ?string $action
 * @property ?string $suivi
 * @property ?StatutCas $statut_apres
 * @property ?int $rectifie_suivi_id
 * @property bool $masque
 * @property bool $sans_consentement
 * @property ?int $legacy_id
 * @property-read Cas $cas
 * @property-read ?User $auteur
 */
#[Fillable(['qualification', 'action', 'suivi', 'date_suivi'])]
class SuiviCas extends Model
{
    /** @use HasFactory<SuiviCasFactory> */
    use AUnUlid, HasFactory;

    protected $table = 'suivis_cas';

    protected static function booted(): void
    {
        // Ajout seul, même pour un super administrateur : seul le masquage motivé est une modification permise.
        static::updating(function (SuiviCas $suivi): void {
            if (array_diff(array_keys($suivi->getDirty()), ['masque', 'motif_masquage', 'updated_at']) !== []) {
                throw new LogicException('Un suivi est en ajout seul : créez un suivi qui le rectifie.');
            }
        });
        static::deleting(fn () => throw new LogicException('Un suivi ne peut pas être supprimé.'));
    }

    protected function casts(): array
    {
        return [
            'action' => 'encrypted',
            'suivi' => 'encrypted',
            'date_suivi' => 'datetime',
            'statut_apres' => StatutCas::class,
            'masque' => 'boolean',
            'sans_consentement' => 'boolean',
        ];
    }

    /** @return BelongsTo<Cas, $this> */
    public function cas(): BelongsTo
    {
        return $this->belongsTo(Cas::class, 'cas_id')->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function auteur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'auteur_id');
    }

    /** @return BelongsTo<SuiviCas, $this> */
    public function rectifie(): BelongsTo
    {
        return $this->belongsTo(self::class, 'rectifie_suivi_id');
    }
}
