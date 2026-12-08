<?php

declare(strict_types=1);

namespace App\Policies;

use App\Domain\Enums\StatutUtilisateur;
use App\Models\User;

/**
 * Gestion des pairs par les administrateurs (SCR-PAI). La cible doit être un pair : un administrateur ne gère pas les comptes
 * administrateurs (gouvernance : super administrateur, hors phase 3), et nul n'agit sur son propre compte (statut, 2FA, formation).
 * Hors périmètre, l'appelant répond 404.
 */
final class UserPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('pairs.voir');
    }

    public function view(User $user, User $cible): bool
    {
        return $user->can('pairs.consulter') && $this->estPair($cible);
    }

    public function create(User $user): bool
    {
        return $user->can('pairs.creer');
    }

    public function update(User $user, User $cible): bool
    {
        return $user->can('pairs.modifier') && $this->gerable($user, $cible);
    }

    public function suspendre(User $user, User $cible): bool
    {
        return $user->can('pairs.suspendre') && $this->gerable($user, $cible) && $cible->statut === StatutUtilisateur::Actif;
    }

    public function reactiver(User $user, User $cible): bool
    {
        return $user->can('pairs.suspendre') && $this->gerable($user, $cible) && $cible->statut === StatutUtilisateur::Suspendu;
    }

    /** Archivage (suppression logique) : actif, suspendu, ou invitation à annuler. */
    public function archiver(User $user, User $cible): bool
    {
        return $user->can('pairs.supprimer') && $this->gerable($user, $cible)
            && (in_array($cible->statut, [StatutUtilisateur::Actif, StatutUtilisateur::Suspendu], true) || $cible->invitationEnAttente());
    }

    public function restaurer(User $user, User $cible): bool
    {
        return $user->can('pairs.supprimer') && $this->gerable($user, $cible) && $cible->statut === StatutUtilisateur::Archive;
    }

    public function reaffecter(User $user, User $cible): bool
    {
        return $user->can('pairs.modifier') && $this->gerable($user, $cible) && $cible->statut !== StatutUtilisateur::EnAttente;
    }

    public function renvoyerInvitation(User $user, User $cible): bool
    {
        return $user->can('pairs.creer') && $this->gerable($user, $cible) && $cible->invitationEnAttente();
    }

    public function reinitialiserDoubleFacteur(User $user, User $cible): bool
    {
        return $user->can('pairs.modifier') && $this->gerable($user, $cible) && $cible->aDoubleFacteur();
    }

    /** Attester ou retirer la formation « mineurs ». */
    public function gererFormation(User $user, User $cible): bool
    {
        return $user->can('pairs.modifier') && $this->gerable($user, $cible) && $cible->statut === StatutUtilisateur::Actif;
    }

    private function gerable(User $user, User $cible): bool
    {
        return $this->estPair($cible) && ! $user->is($cible);
    }

    private function estPair(User $cible): bool
    {
        return $cible->estPair();
    }
}
