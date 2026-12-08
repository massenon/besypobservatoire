<?php

declare(strict_types=1);

namespace App\Domain\Enums;

/** Gravité d'une anomalie relevée à l'import. */
enum GraviteAnomalie: string
{
    case Info = 'info';
    case Avertissement = 'avertissement';
    case Erreur = 'erreur';

    public function libelle(): string
    {
        return match ($this) {
            self::Info => 'Information',
            self::Avertissement => 'Avertissement',
            self::Erreur => 'Erreur',
        };
    }
}
