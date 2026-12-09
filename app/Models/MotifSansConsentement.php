<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Motif paramétrable d'une dérogation au consentement (urgence, danger imminent…), géré dans les référentiels (D-46). */
class MotifSansConsentement extends Referentiel
{
    protected $table = 'motifs_sans_consentement';

    /** @return HasMany<DerogationConsentement, $this> */
    public function derogations(): HasMany
    {
        return $this->hasMany(DerogationConsentement::class, 'motif_id');
    }

    /**
     * Le référentiel affiche le nombre de cas qui l'utilisent.
     *
     * @return BelongsToMany<Cas, $this>
     */
    public function cas(): BelongsToMany
    {
        return $this->belongsToMany(Cas::class, 'derogations_consentement', 'motif_id', 'cas_id');
    }

    public function estUtilise(): bool
    {
        return $this->derogations()->exists();
    }
}
