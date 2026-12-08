<?php

declare(strict_types=1);

namespace App\Domain\Enums;

/** Moyen de recueil du consentement (RG-015). */
enum MoyenRecueil: string
{
    case Oral = 'oral';
    case Ecrit = 'ecrit';
    case Autre = 'autre';

    public function libelle(): string
    {
        return match ($this) {
            self::Oral => 'Oral',
            self::Ecrit => 'Écrit',
            self::Autre => 'Autre',
        };
    }
}
