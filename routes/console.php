<?php

use Illuminate\Support\Facades\Schedule;

/*
 * Planificateur (hébergement cPanel, pas de démon) : un seul cron système chaque minute
 * `php artisan schedule:run` ; il vide la file d'attente par lots courts (docs/DEPLOIEMENT_CPANEL.md §3).
 * Aucune purge de données n'est planifiée : la rétention est illimitée (docs/DECISIONS.md ADR-012).
 */
Schedule::command('queue:work --stop-when-empty --max-time=50 --tries=3')
    ->everyMinute()
    ->withoutOverlapping(5)
    ->runInBackground();

// Nettoyage technique sans donnée métier : jetons de réinitialisation expirés, tâches échouées anciennes.
Schedule::command('auth:clear-resets')->daily();
Schedule::command('queue:prune-failed --hours=168')->daily();
