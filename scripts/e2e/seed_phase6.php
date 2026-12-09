<?php

/* Cas synthétique pour le parcours de la phase 6 (messagerie de cas), pair A. Base locale uniquement ; supprimé par cleanup_local.php. */

use App\Models\Cas;
use App\Models\CategorieCas;
use App\Models\TypeViolence;
use App\Models\User;
use App\Models\Victime;
use Illuminate\Contracts\Console\Kernel;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (! app()->environment('local') || ! str_contains((string) config('database.connections.mysql.database'), 'besypo_laravel')) {
    fwrite(STDERR, "Refus : base ou environnement non local.\n");
    exit(1);
}
$a = User::query()->where('email', 'pair.a.e2e@besypo.invalid')->firstOrFail();
$v = Victime::query()->where('pair_referent_id', $a->id)->where('consentement_actif', true)->firstOrFail();
$cas = Cas::factory()->pourVictime($v)->create([
    'categorie_id' => CategorieCas::query()->orderBy('id')->value('id'), 'type_violence_id' => TypeViolence::query()->orderBy('id')->value('id'),
    'derniere_activite_le' => now()->subDays(45), 'ouvert_le' => now()->subDays(50),
]);
echo $cas->numero."\n";
