<?php

declare(strict_types=1);

namespace App\Domain\Enums;

/** Tranche d'âge d'une victime (PROPOSITION_MINEURS §1). Les deux premières désignent un mineur. */
enum TrancheAge: string
{
    case Moins15 = 'moins_15';
    case De15A17 = '15_17';
    case Majeur = '18_plus';
    case NonPrecise = 'non_precise';

    public function libelle(): string
    {
        return match ($this) {
            self::Moins15 => 'Moins de 15 ans',
            self::De15A17 => '15 à 17 ans',
            self::Majeur => '18 ans et plus',
            self::NonPrecise => 'Non précisée',
        };
    }

    public function estMineur(): bool
    {
        return $this === self::Moins15 || $this === self::De15A17;
    }
}
