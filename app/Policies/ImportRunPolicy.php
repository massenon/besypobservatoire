<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\ImportRun;
use App\Models\User;

/** Rapports d'import : consultation réservée au super administrateur (permission `import.consulter`). */
final class ImportRunPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('import.consulter');
    }

    public function view(User $user, ImportRun $run): bool
    {
        return $user->can('import.consulter');
    }
}
