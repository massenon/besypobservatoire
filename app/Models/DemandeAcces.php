<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Enums\DecisionDemande;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Demande d'inscription d'un pair. Aucun attribut assignable en masse : la décision passe par les Actions.
 *
 * @property int $id
 * @property int $user_id
 * @property DecisionDemande $decision
 * @property string $ip_hash
 * @property ?int $decide_par_id
 * @property ?Carbon $decide_le
 * @property ?string $motif_refus
 * @property ?Carbon $notifiee_le
 * @property-read User $user
 * @property-read ?User $decideur
 */
class DemandeAcces extends Model
{
    protected $table = 'demandes_acces';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'decision' => DecisionDemande::class,
            'decide_le' => 'datetime',
            'notifiee_le' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<User, $this> */
    public function decideur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decide_par_id');
    }

    /** @param Builder<DemandeAcces> $requete */
    public function scopeEnAttente(Builder $requete): void
    {
        $requete->where('decision', DecisionDemande::EnAttente->value);
    }
}
