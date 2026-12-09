<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Rétention technique des notifications (NOTIFICATIONS §7) : lues supprimées après 90 jours, non lues après 180 jours.
 * Ne touche ni aux messages ni à aucune donnée métier (rétention illimitée, ADR-012).
 */
final class PurgerNotifications extends Command
{
    protected $signature = 'besypo:purger-notifications';

    protected $description = 'Supprime les anciennes notifications (lues : 90 jours, non lues : 180 jours)';

    public function handle(): int
    {
        $lues = DB::table('notifications')->whereNotNull('read_at')
            ->where('read_at', '<', now()->subDays((int) config('besypo.notifications.retention_lues_jours', 90)))->delete();
        $nonLues = DB::table('notifications')->whereNull('read_at')
            ->where('created_at', '<', now()->subDays((int) config('besypo.notifications.retention_non_lues_jours', 180)))->delete();
        $this->info($lues.' notification(s) lue(s) et '.$nonLues.' non lue(s) supprimée(s).');

        return self::SUCCESS;
    }
}
