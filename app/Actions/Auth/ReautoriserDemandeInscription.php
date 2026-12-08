<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Domain\Enums\DecisionDemande;
use App\Domain\Enums\StatutUtilisateur;
use App\Models\DemandeAcces;
use App\Models\User;
use App\Services\Journal\Journal;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Un administrateur rouvre une demande refusée : la personne peut être de nouveau examinée (décision client : le refus n'est pas
 * définitif). Le compte repasse `en_attente` (toujours sans accès), la demande `en_attente` ; le motif du refus précédent reste
 * dans le journal. Une nouvelle décision (approuver ou refuser) est ensuite requise.
 */
final class ReautoriserDemandeInscription
{
    public function handle(DemandeAcces $demande, User $admin): void
    {
        $ancienMotif = null;
        $user = DB::transaction(function () use ($demande, &$ancienMotif): User {
            $courante = DemandeAcces::query()->whereKey($demande->getKey())->lockForUpdate()->firstOrFail();
            if ($courante->decision !== DecisionDemande::Refusee) {
                throw new InvalidArgumentException('Seule une demande refusée peut être réautorisée.');
            }
            $ancienMotif = $courante->motif_refus;
            $courante->forceFill([
                'decision' => DecisionDemande::EnAttente,
                'decide_par_id' => null,
                'decide_le' => null,
                'motif_refus' => null,
            ])->save();

            $user = User::query()->findOrFail($courante->user_id);
            $user->forceFill(['statut' => StatutUtilisateur::EnAttente])->save();

            return $user;
        });

        Journal::securite('inscription.reautorisee', $admin, ['cible_ulid' => $user->ulid, 'ancien_motif' => $ancienMotif]);
        $demande->refresh();
    }
}
