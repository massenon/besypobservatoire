<?php

/*
 * Mesure du coût du tableau de bord sur un jeu volumineux SYNTHÉTIQUE (phase 8, D-62). BASE LOCALE UNIQUEMENT.
 * Usage : php scripts/e2e/baseline.php > storage/e2e/baseline.json ; php scripts/e2e/seed_local.php ;
 *         php scripts/e2e/mesures_tableau_bord.php [victimes=30000] [cas=60000] [suivis=150000] ; php scripts/e2e/cleanup_local.php storage/e2e/baseline.json
 * Insère en SQL direct (données fictives, texte chiffré remplacé par un marqueur : le tableau de bord ne lit aucune colonne chiffrée).
 */

use App\Models\User;
use App\Services\TableauDeBord\ServiceTableauDeBord;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (! app()->environment('local') || ! str_contains((string) config('database.connections.mysql.database'), 'besypo_laravel')) {
    fwrite(STDERR, "Refus : base ou environnement non local.\n");
    exit(1);
}
$nbV = (int) ($argv[1] ?? 30000);
$nbC = (int) ($argv[2] ?? 60000);
$nbS = (int) ($argv[3] ?? 150000);

$pairs = User::query()->pairs()->where('email', 'like', '%.invalid')->pluck('id')->all();
$admin = User::query()->where('email', 'admin.e2e@besypo.invalid')->firstOrFail();
$cat = DB::table('categories_cas')->pluck('id')->all();
$vio = DB::table('types_violence')->pluck('id')->all();
$statuts = ['ouvert' => 25, 'en_attente' => 5, 'en_cours' => 25, 'transmis' => 5, 'oriente' => 5, 'perdu_de_vue' => 5, 'abandonne' => 5, 'clos' => 25];
$tirage = [];
foreach ($statuts as $s => $poids) {
    $tirage = array_merge($tirage, array_fill(0, $poids, $s));
}
$maintenant = time();
$t0 = microtime(true);

// Le « gros » pair (premier) porte 5 % des cas ; les autres se partagent le reste, ce qui reproduit un pair très chargé.
$choisirPair = fn (int $i): int => $i % 20 === 0 ? $pairs[0] : $pairs[1 + ($i % (count($pairs) - 1))];

DB::disableQueryLog();
$dejaSeme = getenv('SANS_SEED') === '1'; // relancer la mesure sans reinsérer le jeu
$decalageV = DB::table('victimes')->count();
$decalageC = DB::table('cas')->count(); // numéros uniques même si un premier jeu est déjà présent
for ($d = 0; $d < ($dejaSeme ? 0 : $nbV); $d += 2000) {
    $lot = [];
    for ($i = $d; $i < min($d + 2000, $nbV); $i++) {
        $p = $choisirPair($i);
        $lot[] = ['ulid' => (string) Str::ulid(), 'code' => 'VIC-9999-'.str_pad((string) ($i + $decalageV), 6, '0', STR_PAD_LEFT), 'pair_referent_id' => $p, 'prenom' => 'x', 'nom' => 'x',
            'genre' => 'non_precise', 'tranche_age' => '18_plus', 'situation_matrimoniale' => 'non_precise', 'consentement_actif' => true,
            'created_at' => date('Y-m-d H:i:s', $maintenant - random_int(0, 900) * 86400), 'updated_at' => date('Y-m-d H:i:s')];
    }
    DB::table('victimes')->insert($lot);
}
$vIds = $dejaSeme ? [] : DB::table('victimes')->orderBy('id')->pluck('pair_referent_id', 'id')->all();
$vCles = array_keys($vIds);
for ($d = 0; $d < ($dejaSeme ? 0 : $nbC); $d += 2000) {
    $lot = [];
    for ($i = $d; $i < min($d + 2000, $nbC); $i++) {
        $vid = $vCles[$i % count($vCles)];
        $statut = $tirage[array_rand($tirage)];
        $ouvert = $maintenant - random_int(0, 900) * 86400;
        $actif = random_int(0, 9) < 7 ? $maintenant - random_int(0, 60) * 86400 : $ouvert;
        $lot[] = ['ulid' => (string) Str::ulid(), 'numero' => 'CAS-9999-'.str_pad((string) ($i + $decalageC), 6, '0', STR_PAD_LEFT), 'victime_id' => $vid, 'pair_responsable_id' => $vIds[$vid],
            'categorie_id' => $cat[$i % count($cat)], 'type_violence_id' => $vio[$i % count($vio)], 'statut' => $statut, 'priorite' => 'normale',
            'date_faits' => date('Y-m-d', $ouvert), 'recit' => 'x', 'ouvert_le' => date('Y-m-d H:i:s', $ouvert),
            'clos_le' => in_array($statut, ['clos', 'perdu_de_vue', 'abandonne'], true) ? date('Y-m-d H:i:s', $actif) : null,
            'derniere_activite_le' => date('Y-m-d H:i:s', $actif), 'created_at' => date('Y-m-d H:i:s', $ouvert), 'updated_at' => date('Y-m-d H:i:s')];
    }
    DB::table('cas')->insert($lot);
}
$cIds = $dejaSeme ? [] : DB::table('cas')->orderBy('id')->pluck('id')->all();
for ($d = 0; $d < ($dejaSeme ? 0 : $nbS); $d += 2000) {
    $lot = [];
    for ($i = $d; $i < min($d + 2000, $nbS); $i++) {
        $lot[] = ['ulid' => (string) Str::ulid(), 'cas_id' => $cIds[$i % count($cIds)], 'auteur_id' => $pairs[$i % count($pairs)], 'date_suivi' => date('Y-m-d H:i:s', $maintenant - random_int(0, 400) * 86400),
            'suivi' => 'x', 'masque' => false, 'created_at' => date('Y-m-d H:i:s'), 'updated_at' => date('Y-m-d H:i:s')];
    }
    DB::table('suivis_cas')->insert($lot);
}
printf("jeu inséré : %d victimes, %d cas, %d suivis en %.1f s\n", DB::table('victimes')->count(), DB::table('cas')->count(), DB::table('suivis_cas')->count(), microtime(true) - $t0);
DB::statement('ANALYZE TABLE victimes, cas, suivis_cas');

$service = app(ServiceTableauDeBord::class);
$mesurer = function (string $nom, User $u) use ($service): void {
    $temps = [];
    $requetes = 0;
    $detail = [];
    for ($k = 0; $k < 6; $k++) {
        $n = 0;
        $parRequete = [];
        DB::listen(function ($q) use (&$n, &$parRequete): void {
            $n++;
            $parRequete[] = [round($q->time, 1), substr(preg_replace('/\s+/', ' ', $q->sql), 0, 110)];
        });
        $t = microtime(true);
        $service->calculer($u);
        $temps[] = (microtime(true) - $t) * 1000;
        $requetes = $n;
        $detail = $parRequete;
        // Les écouteurs s'accumulent : on les vide.
        DB::getEventDispatcher()->forget(QueryExecuted::class);
    }
    sort($temps);
    printf("%-22s %2d requêtes, min %.0f ms, médiane %.0f ms, max %.0f ms\n", $nom, $requetes, $temps[0], $temps[3], $temps[5]);
    usort($detail, fn ($a, $b) => $b[0] <=> $a[0]);
    foreach (array_slice($detail, 0, 4) as [$ms, $sql]) {
        printf("    %6.1f ms  %s\n", $ms, $sql);
    }
};
$mesurer('admin', $admin);
$mesurer('pair (très chargé)', User::query()->findOrFail($pairs[0]));
$mesurer('pair (moyen)', User::query()->findOrFail($pairs[1]));
