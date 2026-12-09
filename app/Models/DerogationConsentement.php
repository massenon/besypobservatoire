<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\AUnUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * Justification d'un cas ou d'un suivi enregistré sans consentement actif (D-46) : ajout seul, jamais modifiée ni supprimée.
 *
 * @property int $id
 * @property string $ulid
 * @property int $cas_id
 * @property ?int $suivi_id
 * @property int $motif_id
 * @property ?int $auteur_id
 * @property string $commentaire
 * @property ?Carbon $created_at
 * @property-read MotifSansConsentement $motif
 * @property-read ?User $auteur
 */
class DerogationConsentement extends Model
{
    use AUnUlid;

    protected $table = 'derogations_consentement';

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Une dérogation au consentement est en ajout seul.'));
        static::deleting(fn () => throw new LogicException('Une dérogation au consentement ne peut pas être supprimée.'));
    }

    protected function casts(): array
    {
        return ['commentaire' => 'encrypted'];
    }

    /** @return BelongsTo<Cas, $this> */
    public function cas(): BelongsTo
    {
        return $this->belongsTo(Cas::class, 'cas_id')->withTrashed();
    }

    /** @return BelongsTo<MotifSansConsentement, $this> */
    public function motif(): BelongsTo
    {
        return $this->belongsTo(MotifSansConsentement::class, 'motif_id');
    }

    /** @return BelongsTo<User, $this> */
    public function auteur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'auteur_id');
    }
}
