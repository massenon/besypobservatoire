<?php

declare(strict_types=1);

namespace App\Domain\Enums;

/** Type de valeur d'un paramètre. */
enum TypeParametre: string
{
    case Texte = 'texte';
    case Entier = 'entier';
    case Booleen = 'booleen';
    case Json = 'json';

    public function libelle(): string
    {
        return match ($this) {
            self::Texte => 'Texte',
            self::Entier => 'Entier',
            self::Booleen => 'Oui ou non',
            self::Json => 'Structure',
        };
    }
}
