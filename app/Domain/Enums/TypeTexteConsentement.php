<?php

declare(strict_types=1);

namespace App\Domain\Enums;

/** Type de texte de consentement versionné. */
enum TypeTexteConsentement: string
{
    case Standard = 'standard';
    case Mineur = 'mineur';
    case Legacy = 'legacy';

    public function libelle(): string
    {
        return match ($this) {
            self::Standard => 'Adulte',
            self::Mineur => 'Mineur (représentant légal)',
            self::Legacy => 'Historique importé',
        };
    }
}
