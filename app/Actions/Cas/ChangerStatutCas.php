<?php

declare(strict_types=1);

namespace App\Actions\Cas;

use App\Domain\Enums\StatutCas;
use App\Domain\Enums\TrancheAge;
use App\Domain\Exceptions\ActionCasRefusee;
use App\Domain\Rules\TransitionsStatutCas;
use App\Models\Cas;
use App\Models\SuiviCas;
use App\Models\User;
use App\Services\Journal\Journal;
use App\Services\Notifications\AvisCas;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Changement de statut d'un cas (RG-022) : machine d'états `TransitionsStatutCas`, ligne verrouillée (deux clics = une seule
 * transition), motif obligatoire pour clore et pour rouvrir, trace de chaque transition au journal (de, vers : jamais le motif)
 * ET dans la chronologie par un suivi technique (le motif, chiffré, y est conservé). La date de clôture suit le statut.
 */
final class ChangerStatutCas
{
    public function handle(Cas $cas, StatutCas $vers, User $acteur, ?string $motif = null): Cas
    {
        $motif = $motif === null ? null : mb_substr(trim($motif), 0, 1000);

        return DB::transaction(function () use ($cas, $vers, $acteur, $motif): Cas {
            $courant = $this->verrouiller($cas);
            $de = $courant->statut;
            $this->transitionner($courant, $vers, $acteur, $motif);

            $suivi = new SuiviCas;
            $suivi->forceFill([
                'cas_id' => $courant->id,
                'auteur_id' => $acteur->id,
                'date_suivi' => now(),
                'qualification' => TransitionsStatutCas::estReouverture($de, $vers) ? 'Réouverture du cas' : 'Changement de statut',
                'suivi' => ($motif !== null && $motif !== '') ? $motif : "Le cas est passé au statut « {$vers->libelle()} ».",
                'statut_apres' => $vers,
            ])->save();

            $cas->setRawAttributes($courant->getAttributes(), true);

            return $courant;
        });
    }

    /**
     * Applique la transition sur un cas DÉJÀ verrouillé par l'appelant (utilisé aussi par l'ajout d'un suivi avec nouveau statut).
     * Ne crée aucun suivi.
     */
    public function transitionner(Cas $courant, StatutCas $vers, User $acteur, ?string $motif = null): void
    {
        $de = $courant->statut;
        if (! TransitionsStatutCas::permise($de, $vers)) {
            throw ActionCasRefusee::transition($de);
        }
        if (TransitionsStatutCas::estReouverture($de, $vers)) {
            if (! $acteur->estAdmin()) {
                throw ActionCasRefusee::reouvertureReservee();
            }
            Gate::forUser($acteur)->authorize('rouvrir', $courant);
        } elseif ($vers->estFinal()) {
            Gate::forUser($acteur)->authorize('clore', $courant);
        } else {
            Gate::forUser($acteur)->authorize('changerStatut', $courant);
        }
        if (TransitionsStatutCas::motifObligatoire($de, $vers) && ($motif === null || trim($motif) === '')) {
            throw ActionCasRefusee::motifObligatoire();
        }
        // D-34 amendé : à l'entrée dans un statut final, l'âge « non précisé » n'est toléré que pour un administrateur (motif obligatoire ci-dessus).
        $ageNonPrecise = $vers->estFinal() && $courant->victime->tranche_age === TrancheAge::NonPrecise;
        if ($ageNonPrecise && ! $acteur->estAdmin()) {
            throw ActionCasRefusee::ageAVerifier();
        }

        $courant->forceFill([
            'statut' => $vers,
            'clos_le' => $vers->estFinal() ? now() : null,
            'derniere_activite_le' => now(),
        ])->save();

        Journal::gestion('cas', 'cas.statut_change', $acteur, $courant, [
            'de' => $de->value,
            'vers' => $vers->value,
            'reouverture' => TransitionsStatutCas::estReouverture($de, $vers),
            'age_non_precise' => $ageNonPrecise,
        ]);

        $reouverture = TransitionsStatutCas::estReouverture($de, $vers);
        if ($vers->estFinal() || $reouverture) {
            app(AvisCas::class)->termine($courant, $acteur, $reouverture);
        }
    }

    /** Relit le cas sous verrou ; refuse un cas supprimé. */
    public function verrouiller(Cas $cas): Cas
    {
        $courant = Cas::withTrashed()->whereKey($cas->getKey())->lockForUpdate()->firstOrFail();
        if ($courant->trashed()) {
            throw ActionCasRefusee::supprime();
        }

        return $courant;
    }
}
