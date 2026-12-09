<?php

/* Photographie de l'état de la base locale AVANT un parcours (lue par cleanup_local.php). Base locale uniquement. */

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (! app()->environment('local') || ! str_contains((string) config('database.connections.mysql.database'), 'besypo_laravel')) {
    fwrite(STDERR, "Refus : base ou environnement non local.\n");
    exit(1);
}

echo json_encode([
    'activity' => (int) DB::table('activity_log')->max('id'),
    'param' => DB::table('parametres')->pluck('cle')->all(),
    'notif' => DB::table('notifications')->pluck('id')->all(),
    'seq' => DB::table('sequences_numeros')->get()->map(fn ($l) => (array) $l)->all(),
    'sessions' => DB::table('sessions')->pluck('id')->all(),
    'counts' => collect(['users', 'victimes', 'cas', 'suivis_cas', 'pieces_jointes', 'consentements', 'textes_consentement', 'categories_cas', 'types_violence', 'types_service', 'motifs_sans_consentement', 'attributions_cas', 'derogations_consentement'])->mapWithKeys(fn ($t) => [$t => DB::table($t)->count()])->all(),
]);
