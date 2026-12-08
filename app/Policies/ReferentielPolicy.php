<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Referentiel;
use App\Models\User;

/** Catégories, types de violence et types de service : lecture pour tous les membres, gestion pour les admins (RG-010, RG-011). */
final class ReferentielPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('referentiels.voir');
    }

    public function view(User $user, Referentiel $element): bool
    {
        return $user->can('referentiels.voir');
    }

    public function create(User $user): bool
    {
        return $user->can('referentiels.creer');
    }

    public function update(User $user, Referentiel $element): bool
    {
        return $user->can('referentiels.modifier');
    }

    public function delete(User $user, Referentiel $element): bool
    {
        return $user->can('referentiels.supprimer') && ! $element->estUtilise();
    }
}
