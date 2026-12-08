<?php

declare(strict_types=1);

namespace App\Domain\Enums;

/**
 * Rôles applicatifs (spatie/laravel-permission). La victime n'a pas de compte ; le rôle « guest » est supprimé.
 * Le libellé métier du rôle « pair » est « pair éducateur ».
 */
enum RoleUtilisateur: string
{
    case SuperAdmin = 'super_admin';
    case Admin = 'admin';
    case Pair = 'pair';

    public function libelle(): string
    {
        return match ($this) {
            self::SuperAdmin => 'Super administrateur',
            self::Admin => 'Administrateur',
            self::Pair => 'Pair éducateur',
        };
    }

    public function estAdministratif(): bool
    {
        return $this !== self::Pair;
    }
}
