<?php

declare(strict_types=1);

namespace App\Domain\Exceptions;

use DomainException;

/** Une action sur une victime est refusée par une règle métier (le message est destiné à l'utilisateur connecté). */
final class ActionVictimeRefusee extends DomainException
{
    public static function consentementManquant(): self
    {
        return new self('Le consentement est obligatoire pour enregistrer cette personne.');
    }

    public static function texteConsentementAbsent(): self
    {
        return new self('Aucun texte de consentement n\'est actif : contactez un administrateur.');
    }

    public static function mineurNonHabilite(): self
    {
        return new self('Le dossier d\'une personne mineure ne peut être ouvert que par un pair dont la formation « mineurs » est attestée. Contactez un administrateur.');
    }

    public static function referentInvalide(): self
    {
        return new self('Le pair référent doit être un pair actif.');
    }

    public static function photoInterdite(): self
    {
        return new self('Les photos sont désactivées dans les paramètres ou interdites pour une personne mineure.');
    }

    public static function trop(int $max): self
    {
        return new self("Ce dossier contient déjà {$max} pièces jointes : retirez-en avant d'en ajouter.");
    }

    public static function transition(): self
    {
        return new self('Cette action n\'est pas possible dans l\'état actuel du dossier.');
    }

    public static function motifObligatoire(): self
    {
        return new self('Le motif est obligatoire.');
    }
}
