<?php

/*
 * Jeu synthétique de la phase 7 (rapports et exports), pair A et pair B de seed_local.php. Base locale uniquement ; supprimé par cleanup_local.php.
 * Pair A : 14 cas de 2026 (effectifs >= 5 visibles) + 2 cas d'un autre type (effectifs < 5 masqués). Pair B : 3 cas. Deux notifications pour le pair A.
 */

use App\Models\Cas;
use App\Models\CategorieCas;
use App\Models\TypeService;
use App\Models\TypeViolence;
use App\Models\User;
use App\Models\Victime;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (! app()->environment('local') || ! str_contains((string) config('database.connections.mysql.database'), 'besypo_laravel')) {
    fwrite(STDERR, "Refus : base ou environnement non local.\n");
    exit(1);
}
$a = User::query()->where('email', 'pair.a.e2e@besypo.invalid')->firstOrFail();
$b = User::query()->where('email', 'pair.b.e2e@besypo.invalid')->firstOrFail();
$cat = CategorieCas::query()->orderBy('id')->value('id');
$violences = TypeViolence::query()->orderBy('id')->limit(2)->pluck('id')->all();
$services = TypeService::query()->orderBy('id')->limit(2)->pluck('id')->all();
$va = Victime::query()->where('pair_referent_id', $a->id)->where('consentement_actif', true)->firstOrFail();
$vb = Victime::query()->where('pair_referent_id', $b->id)->where('consentement_actif', true)->firstOrFail();

$faire = function (User $pair, Victime $v, int $violence, string $date) use ($cat, $services): void {
    $c = Cas::factory()->pourVictime($v)->create(['categorie_id' => $cat, 'type_violence_id' => $violence, 'date_faits' => $date, 'derniere_activite_le' => now()]);
    $c->typesService()->sync($services);
};
for ($i = 0; $i < 14; $i++) {
    $faire($a, $va, $violences[0], '2026-0'.(1 + $i % 6).'-10');
}
for ($i = 0; $i < 2; $i++) {
    $faire($a, $va, $violences[1], '2026-02-20');
}
for ($i = 0; $i < 3; $i++) {
    $faire($b, $vb, $violences[0], '2026-04-05');
}
foreach (['Première notification de test', 'Seconde notification de test'] as $titre) {
    DB::table('notifications')->insert([
        'id' => (string) Str::uuid(), 'type' => 'App\\Notifications\\CasDeclare', 'notifiable_type' => User::class, 'notifiable_id' => $a->id,
        'data' => json_encode(['code' => 'cas.declare', 'titre' => $titre, 'url' => '/tableau-de-bord']), 'created_at' => now(), 'updated_at' => now(),
    ]);
}
echo "ok\n";
