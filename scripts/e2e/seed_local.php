<?php

/*
 * Données de parcours navigateur, BASE LOCALE UNIQUEMENT (refuse hors APP_ENV=local). Tout est synthétique, adresses en .invalid.
 * Usage : php scripts/e2e/seed_local.php   puis   php scripts/e2e/cleanup_local.php
 */

use App\Domain\Enums\RoleUtilisateur;
use App\Models\Consentement;
use App\Models\TexteConsentement;
use App\Models\User;
use App\Models\Victime;
use Database\Seeders\ParametresSeeder;
use Database\Seeders\ReferentielsSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\TexteConsentementSeeder;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Hash;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (! app()->environment('local') || ! str_contains((string) config('database.connections.mysql.database'), 'besypo_laravel')) {
    fwrite(STDERR, "Refus : base ou environnement non local.\n");
    exit(1);
}

foreach ([RolesAndPermissionsSeeder::class, ParametresSeeder::class, ReferentielsSeeder::class, TexteConsentementSeeder::class] as $seeder) {
    (new $seeder)->run();
}

$mdp = getenv('E2E_MDP') ?: 'Parcours-Local-Solide-2026!';
$creer = function (string $email, string $prenom, RoleUtilisateur $role, bool $deuxFacteurs = false, array $extra = []) use ($mdp): User {
    $u = User::factory()->state(['password' => Hash::make($mdp), 'email' => $email, 'prenom' => $prenom, 'nom' => 'Parcours', 'ville' => 'Cotonou'] + $extra);
    if ($deuxFacteurs) {
        $u = $u->avecDoubleFacteur();
    }
    $user = $u->create();
    $user->assignRole($role->value);

    return $user;
};

$admin = $creer('admin.e2e@besypo.invalid', 'Admine', RoleUtilisateur::Admin, true);
$a = $creer('pair.a.e2e@besypo.invalid', 'Paire', RoleUtilisateur::Pair);
$b = $creer('pair.b.e2e@besypo.invalid', 'Pairb', RoleUtilisateur::Pair);
$creer('pair.formee.e2e@besypo.invalid', 'Formee', RoleUtilisateur::Pair, false, ['formation_mineurs_validee_le' => now()]);
// Personne SANS consentement actif (phase 5 bis, D-46) : créée en premier pour rester en bas de la liste (tri récent d'abord).
Victime::factory()->pourPair($a)->create(['prenom' => 'Zoe', 'nom' => 'Sansconsentement', 'consentement_actif' => false]);
foreach ([[$a, 'Awa'], [$a, 'Kossi'], [$b, 'Fatou']] as [$pair, $prenom]) {
    $v = Victime::factory()->pourPair($pair)->create(['prenom' => $prenom, 'nom' => 'Fictive']);
    $c = new Consentement;
    $c->forceFill(['victime_id' => $v->id, 'texte_id' => TexteConsentement::query()->firstOrFail()->id, 'accorde' => true, 'moyen_recueil' => 'oral', 'recueilli_par_id' => $pair->id, 'recueilli_le' => now()])->save();
}
echo "ok\n";
