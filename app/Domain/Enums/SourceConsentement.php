<?php

declare(strict_types=1);

namespace App\Domain\Enums;

/** Origine d'un consentement : l'import marque un consentement non démontré à régulariser. */
enum SourceConsentement: string
{
    case Application = 'application';
    case ImportLegacy = 'import_legacy';

    public function libelle(): string
    {
        return match ($this) {
            self::Application => 'Application',
            self::ImportLegacy => 'Import de l\'historique',
        };
    }
}
