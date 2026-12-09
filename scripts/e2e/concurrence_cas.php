<?php

/*
 * EX-CAS-02 : 100 créations de cas CONCURRENTES (10 processus x 10) sur MySQL local = 100 numéros distincts.
 * Base locale uniquement. Prérequis : php scripts/e2e/seed_local.php. Nettoyage : scripts/e2e/cleanup_local.php.
 * Usage : php scripts/e2e/concurrence_cas.php            (processus maître)
 */

use App\Actions\Cas\DeclarerCas;
use App\Models\CategorieCas;
use App\Models\TypeService;
use App\Models\TypeViolence;
use App\Models\User;
use App\Models\Victime;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (! app()->environment('local') || ! str_contains((string) config('database.connections.mysql.database'), 'besypo_laravel')) {
    fwrite(STDERR, "Refus : base ou environnement non local.\n");
    exit(1);
}

$victime = Victime::query()->orderBy('id')->firstOrFail();
$pair = User::query()->findOrFail($victime->pair_referent_id);

if (($argv[1] ?? '') === 'worker') {
    $declarer = app(DeclarerCas::class);
    for ($i = 0; $i < (int) $argv[2]; $i++) {
        $declarer->handle($victime, [
            'date_faits' => now()->subDay()->format('Y-m-d'), 'recit' => 'Récit synthétique de concurrence.',
            'categorie_id' => CategorieCas::query()->value('id'), 'type_violence_id' => TypeViolence::query()->value('id'),
        ], [(int) TypeService::query()->value('id')], $pair);
    }
    exit(0);
}

$avant = DB::table('cas')->count();
$processus = [];
for ($p = 0; $p < 10; $p++) {
    $processus[] = proc_open([PHP_BINARY, __FILE__, 'worker', '10'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $tubes);
    $tous[] = [$processus[$p], $tubes];
}
foreach ($tous as [$proc, $tubes]) {
    stream_get_contents($tubes[1]);
    $erreurs = stream_get_contents($tubes[2]);
    if ($erreurs !== '') {
        echo 'ERREUR worker : '.substr($erreurs, 0, 400)."\n";
    }
    proc_close($proc);
}
$crees = DB::table('cas')->count() - $avant;
$distincts = DB::table('cas')->distinct()->count('numero');
echo "crees={$crees} distincts={$distincts}\n";
exit($crees === 100 && $distincts >= 100 ? 0 : 1);
