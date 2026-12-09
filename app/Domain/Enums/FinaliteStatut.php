<?php

declare(strict_types=1);

namespace App\Domain\Enums;

/**
 * Finalité d'un statut de cas (D-44).
 * - Intermediaire : le cas reste modifiable, le pair responsable peut revenir en arrière.
 * - Final : le cas est en lecture seule pour tous, un motif est obligatoire à l'entrée, seul un administrateur le rouvre (avec motif).
 */
enum FinaliteStatut: string
{
    case Intermediaire = 'intermediaire';
    case Final = 'final';
}
