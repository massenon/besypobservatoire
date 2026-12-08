<?php

declare(strict_types=1);

namespace App\Domain\Enums;

enum Genre: string
{
    case Masculin = 'masculin';
    case Feminin = 'feminin';
    case Autre = 'autre';
    case NonPrecise = 'non_precise';

    public function libelle(): string
    {
        return match ($this) {
            self::Masculin => 'Masculin',
            self::Feminin => 'Féminin',
            self::Autre => 'Autre',
            self::NonPrecise => 'Je préfère ne pas préciser',
        };
    }
}
