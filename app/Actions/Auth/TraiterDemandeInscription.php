<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Domain\Enums\DecisionDemande;
use App\Domain\Enums\StatutUtilisateur;
use App\Models\DemandeAcces;
use App\Models\User;
use App\Notifications\InscriptionApprouvee;
use App\Notifications\InscriptionRefusee;
use App\Services\Journal\Journal;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Décision d'un administrateur sur une demande d'inscription (approuver ou refuser avec motif).
 * Transactionnelle et idempotente : une demande déjà traitée ne peut pas l'être deux fois.
 */
final class TraiterDemandeInscription
{
    public function approuver(DemandeAcces $demande, User $admin): void
    {
        $this->decider($demande, $admin, DecisionDemande::Approuvee, null);
    }

    public function refuser(DemandeAcces $demande, User $admin, string $motif): void
    {
        $motif = trim($motif);
        if ($motif === '' || mb_strlen($motif) > 255) {
            throw new InvalidArgumentException('Le motif du refus est obligatoire (255 caractères maximum).');
        }

        $this->decider($demande, $admin, DecisionDemande::Refusee, $motif);
    }

    private function decider(DemandeAcces $demande, User $admin, DecisionDemande $decision, ?string $motif): void
    {
        $user = DB::transaction(function () use ($demande, $admin, $decision, $motif): User {
            $courante = DemandeAcces::query()->whereKey($demande->getKey())->lockForUpdate()->firstOrFail();
            if ($courante->decision !== DecisionDemande::EnAttente) {
                throw new DemandeDejaTraitee;
            }
            $user = User::query()->findOrFail($courante->user_id);

            if ($user->is($admin)) {
                throw new InvalidArgumentException('Un administrateur ne peut pas traiter sa propre demande.');
            }
            if ($decision === DecisionDemande::Approuvee && $user->email_verified_at === null) {
                throw new AdresseNonVerifiee;
            }

            $courante->forceFill([
                'decision' => $decision,
                'decide_par_id' => $admin->id,
                'decide_le' => now(),
                'motif_refus' => $motif,
            ])->save();

            $user->forceFill([
                'statut' => $decision === DecisionDemande::Approuvee ? StatutUtilisateur::Actif : StatutUtilisateur::Archive,
            ])->save();

            return $user;
        });

        Journal::securite($decision === DecisionDemande::Approuvee ? 'inscription.approuvee' : 'inscription.refusee', $admin, [
            'cible_ulid' => $user->ulid,
            'motif' => $motif,
        ]);

        $user->notify($decision === DecisionDemande::Approuvee ? new InscriptionApprouvee : new InscriptionRefusee((string) $motif));
        $demande->refresh();
    }
}
