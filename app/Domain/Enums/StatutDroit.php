<?php

declare(strict_types=1);

namespace App\Domain\Enums;

/** Avancement d'une demande d'exercice de droit. */
enum StatutDroit: string
{
    case Recue = 'recue';
    case EnCours = 'en_cours';
    case Traitee = 'traitee';
    case Refusee = 'refusee';

    public function libelle(): string
    {
        return match ($this) {
            self::Recue => 'Reçue',
            self::EnCours => 'En cours',
            self::Traitee => 'Traitée',
            self::Refusee => 'Refusée',
        };
    }
}
