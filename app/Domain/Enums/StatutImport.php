<?php

declare(strict_types=1);

namespace App\Domain\Enums;

/** Statut d'une exécution de l'import des données historiques. */
enum StatutImport: string
{
    case EnCours = 'en_cours';
    case Termine = 'termine';
    case Echoue = 'echoue';
    case Annule = 'annule';

    public function libelle(): string
    {
        return match ($this) {
            self::EnCours => 'En cours',
            self::Termine => 'Terminé',
            self::Echoue => 'Échoué',
            self::Annule => 'Annulé',
        };
    }
}
