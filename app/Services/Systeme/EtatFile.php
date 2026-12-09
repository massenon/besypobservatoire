<?php

declare(strict_types=1);

namespace App\Services\Systeme;

use Illuminate\Support\Facades\DB;

/** État de la file de tâches (lecture seule) pour l'onglet Maintenance. */
final class EtatFile
{
    /** @return array{pilote: string, attente: int, echecs: int} */
    public function lire(): array
    {
        return ['pilote' => (string) config('queue.default'), 'attente' => (int) DB::table('jobs')->count(), 'echecs' => (int) DB::table('failed_jobs')->count()];
    }
}
