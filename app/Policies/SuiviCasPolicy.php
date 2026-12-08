<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\SuiviCas;
use App\Models\User;

/** Les suivis sont en ajout seul : jamais de modification ni de suppression, pour personne (une correction est un nouveau suivi). */
final class SuiviCasPolicy
{
    public function view(User $user, SuiviCas $suivi): bool
    {
        return $user->can('suivis.consulter') && $user->can('view', $suivi->cas);
    }

    public function create(User $user, SuiviCas $suivi): bool
    {
        return $user->can('suivis.creer') && $user->can('update', $suivi->cas);
    }

    public function update(User $user, SuiviCas $suivi): bool
    {
        return false;
    }

    public function delete(User $user, SuiviCas $suivi): bool
    {
        return false;
    }
}
