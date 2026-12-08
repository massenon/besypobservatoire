<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\DemandeDroit;
use App\Models\User;

/** Droits des personnes : traités uniquement par les administrateurs habilités (permission `droits.gerer`). */
final class DemandeDroitPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('droits.gerer');
    }

    public function view(User $user, DemandeDroit $demande): bool
    {
        return $user->can('droits.gerer');
    }

    public function update(User $user, DemandeDroit $demande): bool
    {
        return $user->can('droits.gerer');
    }
}
