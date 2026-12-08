<?php

declare(strict_types=1);

namespace App\Domain\Enums;

/** Priorité d'un cas. */
enum PrioriteCas: string
{
    case Normale = 'normale';
    case Haute = 'haute';
    case Urgente = 'urgente';

    public function libelle(): string
    {
        return match ($this) {
            self::Normale => 'Normale',
            self::Haute => 'Haute',
            self::Urgente => 'Urgente',
        };
    }
}
