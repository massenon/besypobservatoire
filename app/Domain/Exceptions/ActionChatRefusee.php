<?php

declare(strict_types=1);

namespace App\Domain\Exceptions;

use DomainException;

/** Une action de messagerie est refusée par une règle métier (message destiné à l'utilisateur connecté). */
final class ActionChatRefusee extends DomainException
{
    public static function messageVide(): self
    {
        return new self('Écrivez un message avant de l\'envoyer.');
    }

    public static function tropLong(int $max): self
    {
        return new self('Un message est limité à '.$max.' caractères.');
    }

    public static function coordonnees(): self
    {
        return new self('Votre message contient une adresse e-mail ou un numéro de téléphone. Retirez-le : la messagerie interne ne doit contenir aucune coordonnée de personne accompagnée.');
    }

    public static function tropRapide(): self
    {
        return new self('Vous écrivez trop vite. Patientez un instant avant d\'envoyer un nouveau message.');
    }

    public static function destinataireInvalide(): self
    {
        return new self('Choisissez un destinataire actif parmi les personnes proposées.');
    }

    public static function sujetObligatoire(): self
    {
        return new self('Indiquez un sujet (150 caractères au plus, sans nom ni détail personnel).');
    }

    public static function archive(): self
    {
        return new self('Cette conversation est une archive en lecture seule.');
    }

    public static function casFinal(): self
    {
        return new self('Le cas est supprimé : la conversation n\'est plus disponible.');
    }

    public static function motifObligatoire(): self
    {
        return new self('Le motif du masquage est obligatoire.');
    }

    public static function masquageReserve(): self
    {
        return new self('Seul un administrateur peut masquer un message.');
    }
}
