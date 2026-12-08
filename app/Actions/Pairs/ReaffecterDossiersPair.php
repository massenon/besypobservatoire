<?php

declare(strict_types=1);

namespace App\Actions\Pairs;

use App\Domain\Enums\StatutUtilisateur;
use App\Domain\Exceptions\ActionPairRefusee;
use App\Models\Cas;
use App\Models\User;
use App\Models\Victime;
use App\Services\Journal\Journal;
use Illuminate\Support\Facades\DB;

/**
 * Réaffectation en masse (EX-PAI-04) : toutes les victimes dont le pair est référent et tous les cas dont il est responsable
 * (clos compris : aucun dossier ne reste chez un pair qui ne voit plus la victime) passent au pair cible, en une transaction.
 * Cible : pair actif, distinct, habilité aux mineurs si des dossiers de mineurs sont concernés. Les suivis gardent leur auteur.
 * Hypothèse Q-10 (transfert sans validation tierce, réservé à l'administrateur) à confirmer par BESYP.
 */
final class ReaffecterDossiersPair
{
    /** @return array{victimes: int, cas: int} */
    public function handle(User $source, User $cible, User $acteur): array
    {
        if ($source->is($cible) || ! $cible->estPair()) {
            throw ActionPairRefusee::cibleInvalide();
        }

        $resultat = DB::transaction(function () use ($source, $cible): array {
            $cibleCourante = User::query()->whereKey($cible->getKey())->lockForUpdate()->firstOrFail();
            if ($cibleCourante->statut !== StatutUtilisateur::Actif) {
                throw ActionPairRefusee::cibleInvalide();
            }
            $mineurs = Victime::query()->withTrashed()->where('pair_referent_id', $source->id)->whereIn('tranche_age', Victime::tranchesMineures())->exists();
            if ($mineurs && $cibleCourante->formation_mineurs_validee_le === null) {
                throw ActionPairRefusee::cibleNonHabilitee();
            }

            $victimes = Victime::query()->where('pair_referent_id', $source->id)->count();
            $cas = Cas::query()->where('pair_responsable_id', $source->id)->count();

            // Les éléments supprimés logiquement suivent (restauration sans orphelin).
            Victime::query()->withTrashed()->where('pair_referent_id', $source->id)->update(['pair_referent_id' => $cible->id]);
            Cas::query()->withTrashed()->where('pair_responsable_id', $source->id)->update(['pair_responsable_id' => $cible->id]);

            return ['victimes' => $victimes, 'cas' => $cas];
        });

        Journal::gestion('pairs', 'pair.dossiers_reaffectes', $acteur, $source, ['cible_ulid' => $cible->ulid] + $resultat);

        return $resultat;
    }
}
