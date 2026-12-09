<?php

declare(strict_types=1);

namespace App\Domain\Exceptions;

use App\Actions\Cas\JustifierSansConsentement;
use App\Domain\Enums\StatutCas;
use DomainException;

/** Une action sur un cas ou un suivi est refusée par une règle métier (message destiné à l'utilisateur connecté). */
final class ActionCasRefusee extends DomainException
{
    public static function victimeIntrouvable(): self
    {
        return new self('Choisissez une personne accompagnée de votre périmètre.');
    }

    public static function sansConsentement(): self
    {
        return new self('Cette personne n\'a pas de consentement actif : recueillez-le à nouveau, ou justifiez l\'exception (motif et commentaire obligatoires).');
    }

    public static function referentInactif(): self
    {
        return new self('Le pair référent de cette personne n\'est pas actif : changez le référent de la fiche d\'abord.');
    }

    public static function referentielInvalide(): self
    {
        return new self('La catégorie, le type de violence ou le type de service choisi n\'est plus disponible.');
    }

    public static function serviceObligatoire(): self
    {
        return new self('Choisissez au moins un type de service.');
    }

    public static function transition(StatutCas $de): self
    {
        return new self("Transition non autorisée depuis le statut « {$de->libelle()} ».");
    }

    public static function reouvertureReservee(): self
    {
        return new self('La réouverture est réservée aux administrateurs.');
    }

    public static function motifObligatoire(): self
    {
        return new self('Le motif est obligatoire pour cette action.');
    }

    public static function cloture(): self
    {
        return new self('Ce cas est en statut final (clos, perdu de vue ou abandonné) : il est en lecture seule. Un administrateur peut le rouvrir.');
    }

    public static function ageAVerifier(): self
    {
        return new self('L\'âge de la personne n\'est pas précisé : précisez-le sur sa fiche, ou demandez à un administrateur de terminer ce cas.');
    }

    public static function suivi(): self
    {
        return new self('Saisissez au moins l\'action menée ou le suivi.');
    }

    public static function suiviIntrouvable(): self
    {
        return new self('Le suivi à rectifier est introuvable dans ce cas.');
    }

    public static function supprime(): self
    {
        return new self('Ce cas est dans la corbeille : restaurez-le d\'abord.');
    }

    public static function victimeSupprimee(): self
    {
        return new self('La fiche de la personne est dans la corbeille : restaurez-la avant ce cas.');
    }

    public static function dejaSupprime(): self
    {
        return new self('Cette action n\'est pas possible dans l\'état actuel du cas.');
    }

    public static function trop(int $max): self
    {
        return new self("Ce cas contient déjà {$max} pièces jointes : retirez-en avant d'en ajouter.");
    }

    public static function pieceNonRetirable(): self
    {
        return new self('Seul l\'administrateur ou la personne qui a ajouté cette pièce peut la retirer.');
    }

    public static function derogationInvalide(): self
    {
        return new self('Pour enregistrer sans consentement actif, choisissez un motif et saisissez un commentaire d\'au moins '.JustifierSansConsentement::COMMENTAIRE_MIN.' caractères.');
    }

    public static function attributionReservee(): self
    {
        return new self('L\'attribution d\'un cas est réservée aux administrateurs.');
    }

    public static function cibleAttributionInvalide(): self
    {
        return new self('Choisissez un pair actif, différent du pair actuellement responsable.');
    }

    public static function cibleNonHabilitee(): self
    {
        return new self('Ce pair n\'a pas la formation « mineurs » attestée : il ne peut pas recevoir un cas concernant une personne mineure.');
    }

    public static function attributionImpossibleFinal(): self
    {
        return new self('Un cas en statut final est en lecture seule : rouvrez-le avant de l\'attribuer.');
    }
}
