<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\User;

/** Paramètres de l'organisation : lecture et modification réservées aux administrateurs (EX-PAR-04). */
final class ParametrePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('parametres.voir');
    }

    public function update(User $user): bool
    {
        return $user->can('parametres.modifier');
    }
}
