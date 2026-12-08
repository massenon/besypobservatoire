<?php

declare(strict_types=1);

namespace App\Domain\Rules;

use App\Domain\Enums\StatutUtilisateur;

/**
 * Cycle de vie d'un compte de pair (RG-002) : en_attente -> actif (approbation + invitation acceptée), actif <-> suspendu,
 * actif ou suspendu -> archive, archive -> actif. Aucune suppression physique.
 * Une invitation non acceptée (compte `en_attente` sans mot de passe) peut être annulée par archivage.
 */
final class CycleVieCompte
{
    public static function transitionPossible(StatutUtilisateur $de, StatutUtilisateur $vers, bool $invitationEnAttente = false): bool
    {
        return match ($de) {
            StatutUtilisateur::EnAttente => $vers === StatutUtilisateur::Archive && $invitationEnAttente,
            StatutUtilisateur::Actif => in_array($vers, [StatutUtilisateur::Suspendu, StatutUtilisateur::Archive], true),
            StatutUtilisateur::Suspendu => in_array($vers, [StatutUtilisateur::Actif, StatutUtilisateur::Archive], true),
            StatutUtilisateur::Archive => $vers === StatutUtilisateur::Actif,
        };
    }
}
