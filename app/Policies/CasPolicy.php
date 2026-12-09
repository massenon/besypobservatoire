<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Cas;
use App\Models\User;
use App\Models\Victime;

/**
 * Un pair n'accède qu'aux cas dont il est responsable ; un admin à tous (mineurs : habilitation requise).
 * Un cas supprimé logiquement n'est visible que de ceux qui peuvent le restaurer (corbeille administrateur).
 * Les règles d'ÉTAT (cas clos, consentement retiré, transitions) sont tenues par les Actions, jamais par la Policy.
 */
final class CasPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('cas.voir');
    }

    public function view(User $user, Cas $cas): bool
    {
        return $user->can('cas.consulter') && $this->dansLePerimetre($user, $cas) && (! $cas->trashed() || $user->can('cas.restaurer'));
    }

    public function create(User $user): bool
    {
        return $user->can('cas.creer');
    }

    public function update(User $user, Cas $cas): bool
    {
        return $user->can('cas.modifier') && ! $cas->trashed() && $this->dansLePerimetre($user, $cas);
    }

    public function delete(User $user, Cas $cas): bool
    {
        return $user->can('cas.supprimer') && ! $cas->trashed() && $this->dansLePerimetre($user, $cas);
    }

    public function restore(User $user, Cas $cas): bool
    {
        return $user->can('cas.restaurer') && $this->dansLePerimetre($user, $cas);
    }

    public function attribuer(User $user, Cas $cas): bool
    {
        return $user->estAdmin() && $user->can('cas.attribuer') && ! $cas->trashed() && $this->dansLePerimetre($user, $cas);
    }

    public function changerStatut(User $user, Cas $cas): bool
    {
        return $user->can('cas.changer_statut') && ! $cas->trashed() && $this->dansLePerimetre($user, $cas);
    }

    public function clore(User $user, Cas $cas): bool
    {
        return $user->can('cas.clore') && $this->changerStatut($user, $cas);
    }

    /** Réouverture d'un cas clos : administrateurs seulement (RG-022). */
    public function rouvrir(User $user, Cas $cas): bool
    {
        return $user->estAdmin() && $this->changerStatut($user, $cas);
    }

    public function ajouterSuivi(User $user, Cas $cas): bool
    {
        return $user->can('suivis.creer') && $this->update($user, $cas);
    }

    /** Masquer (ou rétablir) un suivi : administrateurs, avec motif. */
    public function masquerSuivi(User $user, Cas $cas): bool
    {
        return $user->estAdmin() && $user->can('suivis.supprimer') && ! $cas->trashed() && $this->dansLePerimetre($user, $cas);
    }

    public function gererPieces(User $user, Cas $cas): bool
    {
        return $this->update($user, $cas);
    }

    /** Rubrique « signalement » : le pair alerte, il ne décide pas seul (PROPOSITION_MINEURS §3). */
    public function signaler(User $user, Cas $cas): bool
    {
        return $user->estAdmin() && $this->update($user, $cas);
    }

    private function dansLePerimetre(User $user, Cas $cas): bool
    {
        if ($cas->victime->estMineur() && ! Victime::peutConsulterMineurs($user)) {
            return false;
        }

        return $user->estAdmin() || $cas->pair_responsable_id === $user->id;
    }
}
