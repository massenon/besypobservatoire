<?php

declare(strict_types=1);

namespace App\Domain\Enums;

/** Droits des personnes (RG-042). */
enum TypeDroit: string
{
    case Acces = 'acces';
    case Rectification = 'rectification';
    case Effacement = 'effacement';
    case Opposition = 'opposition';

    public function libelle(): string
    {
        return match ($this) {
            self::Acces => 'Accès',
            self::Rectification => 'Rectification',
            self::Effacement => 'Effacement',
            self::Opposition => 'Opposition',
        };
    }
}
