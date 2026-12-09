<?php

/*
 * Jeu synthétique de la phase 8 (tableau de bord, recherche globale), APRÈS seed_local.php et seed_phase7.php. Base locale uniquement ;
 * supprimé par cleanup_local.php. Écrit storage/e2e/phase8.json (numéros des cas du pair B, pour vérifier l'étanchéité de la recherche).
 */

use App\Domain\Enums\RoleUtilisateur;
use App\Domain\Enums\StatutCas;
use App\Models\Cas;
use App\Models\CategorieCas;
use App\Models\DemandeDroit;
use App\Models\SuiviCas;
use App\Models\TypeViolence;
use App\Models\User;
use App\Models\Victime;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Hash;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (! app()->environment('local') || ! str_contains((string) config('database.connections.mysql.database'), 'besypo_laravel')) {
    fwrite(STDERR, "Refus : base ou environnement non local.\n");
    exit(1);
}
$mdp = getenv('E2E_MDP') ?: 'Parcours-Local-Solide-2026!';
$a = User::query()->where('email', 'pair.a.e2e@besypo.invalid')->firstOrFail();
$b = User::query()->where('email', 'pair.b.e2e@besypo.invalid')->firstOrFail();
$cat = CategorieCas::query()->orderBy('id')->value('id');
$vio = TypeViolence::query()->orderBy('id')->value('id');
$va = Victime::query()->where('pair_referent_id', $a->id)->where('consentement_actif', true)->firstOrFail();

$faire = function (Victime $v, StatutCas $statut, array $attr = []) use ($cat, $vio): Cas {
    return Cas::factory()->pourVictime($v)->avecStatut($statut)->create($attr + ['categorie_id' => $cat, 'type_violence_id' => $vio, 'derniere_activite_le' => now(), 'date_faits' => now()->subDays(random_int(1, 300))->format('Y-m-d')])
        ->fresh();
};
// Cas à relancer et statuts variés pour le pair A.
foreach ([StatutCas::EnCours, StatutCas::EnCours, StatutCas::Ouvert] as $s) {
    $faire($va, $s, ['derniere_activite_le' => now()->subDays(45)]);
}
$faire($va, StatutCas::Oriente);
$faire($va, StatutCas::Clos);
$faire($va, StatutCas::EnAttente);
$cas = Cas::query()->where('pair_responsable_id', $a->id)->orderByDesc('id')->first();
foreach ([0, 2, 5] as $jours) {
    SuiviCas::factory()->create(['cas_id' => $cas->id, 'auteur_id' => $a->id, 'date_suivi' => now()->subDays($jours)]);
}

DemandeDroit::factory()->create(['recue_le' => now()->subDays(40), 'echeance_le' => now()->subDays(10)->startOfDay()]);
DemandeDroit::factory()->create(['recue_le' => now()->subDays(25), 'echeance_le' => now()->addDays(5)->startOfDay()]);

User::factory()->state(['password' => Hash::make($mdp), 'email' => 'admin.sans2fa.e2e@besypo.invalid', 'prenom' => 'Sans', 'nom' => 'Facteur'])->create()->assignRole(RoleUtilisateur::Admin->value);
User::factory()->state(['password' => Hash::make($mdp), 'email' => 'super.e2e@besypo.invalid', 'prenom' => 'Super', 'nom' => 'Parcours'])->avecDoubleFacteur()->create()->assignRole(RoleUtilisateur::SuperAdmin->value);

file_put_contents(__DIR__.'/../../storage/e2e/phase8.json', json_encode([
    'numeros_pair_b' => Cas::query()->where('pair_responsable_id', $b->id)->pluck('numero')->all(),
    'numeros_pair_a' => Cas::query()->where('pair_responsable_id', $a->id)->pluck('numero')->all(),
]));
echo "ok\n";
