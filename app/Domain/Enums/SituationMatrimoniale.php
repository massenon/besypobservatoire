<?php

declare(strict_types=1);

namespace App\Domain\Enums;

/** Situation matrimoniale d'une victime (valeurs legacy libres normalisées à l'import). */
enum SituationMatrimoniale: string
{
    case Celibataire = 'celibataire';
    case Marie = 'marie';
    case Divorce = 'divorce';
    case Veuf = 'veuf';
    case UnionLibre = 'union_libre';
    case NonPrecise = 'non_precise';

    public function libelle(): string
    {
        return match ($this) {
            self::Celibataire => 'Célibataire',
            self::Marie => 'Marié(e)',
            self::Divorce => 'Divorcé(e)',
            self::Veuf => 'Veuf ou veuve',
            self::UnionLibre => 'Union libre',
            self::NonPrecise => 'Non précisée',
        };
    }
}
