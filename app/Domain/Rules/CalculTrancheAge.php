<?php

declare(strict_types=1);

namespace App\Domain\Rules;

use App\Domain\Enums\TrancheAge;
use DateTimeInterface;

/**
 * Tranche d'âge d'une victime à partir de sa date de naissance (PROPOSITION_MINEURS §1).
 * Les seuils sont des paramètres (jamais figés ici) : les valeurs par défaut sont PROVISOIRES, à fixer par le juriste.
 */
final class CalculTrancheAge
{
    public function __construct(
        private readonly int $ageMajorite = 18,
        private readonly int $ageJeuneEnfant = 15,
    ) {}

    public function depuis(?DateTimeInterface $naissance, DateTimeInterface $maintenant): TrancheAge
    {
        if ($naissance === null || $naissance > $maintenant) {
            return TrancheAge::NonPrecise;
        }

        $age = $naissance->diff($maintenant)->y;

        return match (true) {
            $age < $this->ageJeuneEnfant => TrancheAge::Moins15,
            $age < $this->ageMajorite => TrancheAge::De15A17,
            default => TrancheAge::Majeur,
        };
    }
}
