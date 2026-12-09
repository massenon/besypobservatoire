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

// Phase 6 : rappels de cas sans suivi (matin), résumé quotidien des nouveaux cas aux administrateurs (08:00), rétention des
// notifications (nuit). Ces commandes ne purgent aucune donnée métier. Fuseau : celui de l'application (config/app.php).
Schedule::command('besypo:rappeler-cas-sans-suivi')->dailyAt('07:30')->withoutOverlapping(30);
Schedule::command('besypo:resume-quotidien')->dailyAt('08:00')->withoutOverlapping(30);
Schedule::command('besypo:purger-notifications')->dailyAt('03:15')->withoutOverlapping(30);

// Phase 7 : suppression des fichiers d'export expirés (24 h). La trace de chaque export reste dans le journal.
Schedule::command('besypo:purger-exports')->hourly()->withoutOverlapping(30);
