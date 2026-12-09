<?php

declare(strict_types=1);

use App\Domain\Enums\TypeRapport;
use App\Models\Cas;
use App\Models\CategorieCas;
use App\Models\TypeService;
use App\Models\TypeViolence;
use App\Models\Victime;
use App\Services\Rapports\FiltresRapport;
use App\Services\Rapports\ServiceRapports;

/*
 * Parité des six rapports legacy (PLAN_DE_TESTS §8) sur un jeu de référence SYNTHÉTIQUE. Le jeu est décrit au format du legacy
 * (profils avec genre et pair, cas avec date, catégorie, violence, services) ; l'ORACLE calcule les chiffres comme les requêtes de
 * rapport*.php (comptage par mois, genre, pair, type, catégorie, service) en PHP pur, sans passer par Eloquent ; le test charge ensuite
 * le même jeu dans la base et compare cellule par cellule. Écarts documentés : mois regroupés par année, cas supprimés exclus.
 */

/** @return array{profils: list<array<string, mixed>>, cas: list<array<string, mixed>>} */
function jeuLegacy(): array
{
    $profils = [
        ['id' => 1, 'genre' => 'feminin', 'pair' => 'A'], ['id' => 2, 'genre' => 'masculin', 'pair' => 'A'],
        ['id' => 3, 'genre' => 'feminin', 'pair' => 'B'], ['id' => 4, 'genre' => 'autre', 'pair' => 'B'],
        ['id' => 5, 'genre' => 'non_precise', 'pair' => 'A'],
    ];
    $cas = [
        ['profil' => 1, 'date' => '2025-01-05', 'cat' => 0, 'viol' => 0, 'serv' => [0]],
        ['profil' => 1, 'date' => '2025-01-20', 'cat' => 0, 'viol' => 1, 'serv' => [0, 1]],
        ['profil' => 2, 'date' => '2025-02-11', 'cat' => 1, 'viol' => 0, 'serv' => [1]],
        ['profil' => 3, 'date' => '2025-02-12', 'cat' => 1, 'viol' => 1, 'serv' => [0]],
        ['profil' => 3, 'date' => '2025-03-01', 'cat' => 0, 'viol' => 0, 'serv' => [0, 1]],
        ['profil' => 4, 'date' => '2025-03-15', 'cat' => 1, 'viol' => 1, 'serv' => [1]],
        ['profil' => 5, 'date' => '2024-03-15', 'cat' => 0, 'viol' => 0, 'serv' => [0]], // même mois qu'un autre, autre année
        ['profil' => 2, 'date' => '2025-03-30', 'cat' => 0, 'viol' => 1, 'serv' => [1]],
    ];

    return ['profils' => $profils, 'cas' => $cas];
}

it('donne les mêmes chiffres que les requêtes du legacy sur le jeu de référence', function () {
    $admin = admin();
    $pairs = ['A' => pair(), 'B' => pair()];
    referentielsDeBase();
    $cats = CategorieCas::query()->orderBy('id')->limit(2)->pluck('id')->all();
    $viols = TypeViolence::query()->orderBy('id')->limit(2)->pluck('id')->all();
    $servs = TypeService::query()->orderBy('id')->limit(2)->pluck('id')->all();
    $jeu = jeuLegacy();

    $victimes = [];
    foreach ($jeu['profils'] as $p) {
        $victimes[$p['id']] = victimePour($pairs[$p['pair']], ['genre' => $p['genre'], 'tranche_age' => '18_plus']);
    }
    Victime::query()->update(['created_at' => '2025-01-01 10:00:00']); // enregistrées en 2025, comme le jeu legacy
    foreach ($jeu['cas'] as $c) {
        $cas = casPour($pairs[$jeu['profils'][$c['profil'] - 1]['pair']], [
            'date_faits' => $c['date'], 'categorie_id' => $cats[$c['cat']], 'type_violence_id' => $viols[$c['viol']],
        ], $victimes[$c['profil']]);
        $cas->typesService()->sync(array_map(fn ($i) => $servs[$i], $c['serv']));
    }
    // Cas supprimé : exclu du rapport (écart documenté), comme un cas supprimé logiquement du legacy.
    $supprime = casPour($pairs['A'], ['date_faits' => '2025-01-06'], $victimes[1]);
    $supprime->delete();

    $oracle2025 = array_values(array_filter($jeu['cas'], fn ($c) => str_starts_with($c['date'], '2025')));
    $calc = fn (TypeRapport $t, array $f = ['annee' => 2025]) => app(ServiceRapports::class)->calculer($t, $admin, FiltresRapport::depuis($f));

    // rapport_type_violence.php / rapport_category.php : comptage par type
    foreach ([[TypeRapport::Violence, 'viol'], [TypeRapport::Categorie, 'cat']] as [$type, $cle]) {
        $t = $calc($type);
        foreach ([0, 1] as $i) {
            $attendu = count(array_filter($oracle2025, fn ($c) => $c[$cle] === $i));
            expect($t->lignes[$i]['valeurs'][0])->toBe($attendu, "$type->value ligne $i");
        }
        expect($t->totaux[0])->toBe(count($oracle2025));
    }

    // rapport_type_service.php : un cas à deux services compte dans chaque ligne (écart : total en cas distincts)
    $t = $calc(TypeRapport::Service);
    foreach ([0, 1] as $i) {
        $attendu = count(array_filter($oracle2025, fn ($c) => in_array($i, $c['serv'], true)));
        expect($t->lignes[$i]['valeurs'][0])->toBe($attendu);
    }
    expect($t->totaux[0])->toBe(count($oracle2025));

    // rapport.php : par mois et par genre (le legacy mélangeait les années ; ici le mois porte son année)
    $t = $calc(TypeRapport::MoisSexe);
    $genres = ['masculin', 'feminin', 'autre', 'non_precise'];
    foreach ($t->lignes as $idx => $ligne) {
        $mois = $idx + 1;
        $dans = array_filter($oracle2025, fn ($c) => (int) substr($c['date'], 5, 2) === $mois);
        foreach ($genres as $g => $genre) {
            $attendu = count(array_filter($dans, fn ($c) => $jeu['profils'][$c['profil'] - 1]['genre'] === $genre));
            expect($ligne['valeurs'][$g])->toBe($attendu, "mois $mois $genre");
        }
        expect($ligne['valeurs'][4])->toBe(count($dans))->and($ligne['valeurs'][5])->toBe(count(array_unique(array_column($dans, 'profil'))));
    }
    expect($t->lignes)->toHaveCount(12);

    // rapport_pair.php : victimes (référent) et cas par pair
    $t = $calc(TypeRapport::Pair);
    $parNom = [];
    foreach ($t->lignes as $l) {
        $parNom[$l['libelle']] = $l['valeurs'];
    }
    foreach ($pairs as $cle => $p) {
        $attenduVic = count(array_filter($jeu['profils'], fn ($pr) => $pr['pair'] === $cle));
        $attenduCas = count(array_filter($oracle2025, fn ($c) => $jeu['profils'][$c['profil'] - 1]['pair'] === $cle));
        expect($parNom[$p->nomComplet()][0])->toBe($attenduVic)->and($parNom[$p->nomComplet()][1])->toBe($attenduCas);
    }

    // rapport_general.php : totaux (cas sur la période, hors supprimés)
    $t = $calc(TypeRapport::General);
    $general = array_column($t->lignes, 'valeurs', 'libelle');
    expect($general['Cas déclarés'][0])->toBe(count($oracle2025));
    expect(Cas::query()->count())->toBe(count($jeu['cas']));
});
