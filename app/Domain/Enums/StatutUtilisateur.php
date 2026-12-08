<?php

declare(strict_types=1);

namespace App\Domain\Enums;

/** Statut d'un compte du personnel. Seul « actif » peut ouvrir une session (RG-002). */
enum StatutUtilisateur: string
{
    case EnAttente = 'en_attente';
    case Actif = 'actif';
    case Suspendu = 'suspendu';
    case Archive = 'archive';

    public function libelle(): string
    {
        return match ($this) {
            self::EnAttente => 'En attente',
            self::Actif => 'Actif',
            self::Suspendu => 'Suspendu',
            self::Archive => 'Archivé',
        };
    }
}
