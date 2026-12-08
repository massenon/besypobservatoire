<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Cas;
use App\Models\User;
use App\Models\Victime;

/** Un pair n'accède qu'aux cas dont il est responsable ; un admin à tous (mineurs : habilitation requise). */
final class CasPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('cas.voir');
    }

    public function view(User $user, Cas $cas): bool
    {
        return $user->can('cas.consulter') && $this->dansLePerimetre($user, $cas);
    }

    public function create(User $user): bool
    {
        return $user->can('cas.creer');
    }

    public function update(User $user, Cas $cas): bool
    {
        return $user->can('cas.modifier') && $this->dansLePerimetre($user, $cas);
    }

    public function delete(User $user, Cas $cas): bool
    {
        return $user->can('cas.supprimer') && $this->dansLePerimetre($user, $cas);
    }

    public function restore(User $user, Cas $cas): bool
    {
        return $user->can('cas.restaurer');
    }

    public function attribuer(User $user, Cas $cas): bool
    {
        return $user->can('cas.attribuer');
    }

    private function dansLePerimetre(User $user, Cas $cas): bool
    {
        if ($cas->victime->estMineur() && ! Victime::peutConsulterMineurs($user)) {
            return false;
        }

        return $user->estAdmin() || $cas->pair_responsable_id === $user->id;
    }
}
