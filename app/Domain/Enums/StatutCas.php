<?php

declare(strict_types=1);

namespace App\Domain\Enums;

/** Statuts d'un cas (RG-022). Les transitions sont définies en phase 5 dans Domain/Rules. */
enum StatutCas: string
{
    case Ouvert = 'ouvert';
    case EnCours = 'en_cours';
    case Transmis = 'transmis';
    case Clos = 'clos';

    public function libelle(): string
    {
        return match ($this) {
            self::Ouvert => 'Ouvert',
            self::EnCours => 'En cours',
            self::Transmis => 'Transmis',
            self::Clos => 'Clos',
        };
    }
}
