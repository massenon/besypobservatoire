<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\User;
use App\Models\Victime;

/**
 * Un pair n'accède qu'à SES victimes ; un admin à toutes ; un dossier de mineur exige l'habilitation (formation ou permission).
 * Hors périmètre, l'appelant répond 404 (pas 403) pour ne pas révéler l'existence du dossier.
 */
final class VictimePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('victimes.voir');
    }

    public function view(User $user, Victime $victime): bool
    {
        return $user->can('victimes.consulter') && $this->dansLePerimetre($user, $victime);
    }

    public function create(User $user): bool
    {
        return $user->can('victimes.creer');
    }

    public function update(User $user, Victime $victime): bool
    {
        return $user->can('victimes.modifier') && $this->dansLePerimetre($user, $victime);
    }

    public function delete(User $user, Victime $victime): bool
    {
        return $user->can('victimes.supprimer') && $this->dansLePerimetre($user, $victime);
    }

    public function restore(User $user, Victime $victime): bool
    {
        return $user->can('victimes.restaurer');
    }

    /** Changer le pair référent : administrateur seulement. */
    public function reaffecter(User $user, Victime $victime): bool
    {
        return $user->estAdmin() && $user->can('victimes.modifier') && $this->dansLePerimetre($user, $victime);
    }

    /** Recueillir ou retirer un consentement : l'administrateur ou le pair référent. */
    public function gererConsentement(User $user, Victime $victime): bool
    {
        return $user->can('victimes.modifier') && $this->dansLePerimetre($user, $victime);
    }

    /** Ajouter ou retirer une pièce jointe. */
    public function gererPieces(User $user, Victime $victime): bool
    {
        return $this->update($user, $victime);
    }

    public function viewDonneesSensibles(User $user, Victime $victime): bool
    {
        return $user->can('victimes.consulter_donnees_sensibles') && $this->dansLePerimetre($user, $victime) && ! $victime->estMineur();
    }

    private function dansLePerimetre(User $user, Victime $victime): bool
    {
        if ($victime->estMineur() && ! Victime::peutConsulterMineurs($user)) {
            return false;
        }

        return $user->estAdmin() || $victime->pair_referent_id === $user->id;
    }
}
