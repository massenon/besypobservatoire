<?php

declare(strict_types=1);

namespace App\Domain\Enums;

/** Décision prise sur une demande d'inscription de pair. */
enum DecisionDemande: string
{
    case EnAttente = 'en_attente';
    case Approuvee = 'approuvee';
    case Refusee = 'refusee';

    public function libelle(): string
    {
        return match ($this) {
            self::EnAttente => 'En attente',
            self::Approuvee => 'Approuvée',
            self::Refusee => 'Refusée',
        };
    }
}
