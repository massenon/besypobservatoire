<?php

declare(strict_types=1);

use App\Domain\Enums\RoleUtilisateur;
use App\Domain\Enums\StatutCas;
use App\Domain\Enums\StatutDroit;
use App\Domain\Enums\TrancheAge;
use App\Livewire\Admin\Pairs\Index as PairsIndex;
use App\Livewire\Cas\Index as CasIndex;
use App\Livewire\Partage\TableauDeBord;
use App\Livewire\Rapports\Index;
use App\Livewire\Victimes\Index as VictimesIndex;
use App\Models\Cas;
use App\Models\DemandeDroit;
use App\Models\SuiviCas;
use App\Models\User;
use App\Services\TableauDeBord\ServiceTableauDeBord;
use Database\Seeders\ReferentielsSeeder;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;

beforeEach(function () {
    $this->admin = admin();
    $this->pairA = pair();
    $this->pairB = pair();
});

/** Cas du pair, au statut donné, avec activité récente sauf indication contraire. */
function casDuPair(User $pair, StatutCas $statut = StatutCas::Ouvert, array $attributs = []): Cas
{
    return casPour($pair, $attributs + ['statut' => $statut, 'clos_le' => $statut->estFinal() ? now() : null]);
}

/** Valeurs affichées des indicateurs cliquables : data-kpi => [valeur, href]. */
function kpisAffiches(string $html): array
{
    preg_match_all('/<a class="kpi" href="([^"]+)"[^>]*data-kpi="([^"]+)">(.*?)<\/a>/s', $html, $m, PREG_SET_ORDER);
    $sortie = [];
    foreach ($m as [, $href, $cle, $contenu]) {
        preg_match('/kpi-value">\s*([\d\x{202f}\x{a0} ]+)\s*</u', $contenu, $v);
        $sortie[$cle] = [(int) preg_replace('/\D/', '', $v[1] ?? ''), html_entity_decode($href)];
    }

    return $sortie;
}

/** Total de la liste vers laquelle un indicateur renvoie (mêmes paramètres d'adresse, même composant que la page). */
function totalDeLaListe(User $acteur, string $href): int
{
    $url = parse_url($href);
    parse_str($url['query'] ?? '', $params);
    $chemin = $url['path'] ?? '';
    $classe = match (true) {
        str_ends_with($chemin, '/cas') => CasIndex::class,
        str_ends_with($chemin, '/victimes') => VictimesIndex::class,
        str_ends_with($chemin, '/pairs') => PairsIndex::class,
        default => throw new RuntimeException('Liste inconnue : '.$chemin),
    };
    $t = Livewire::withQueryParams($params)->actingAs($acteur)->test($classe);
    $donnee = match ($classe) {
        CasIndex::class => 'cas',
        VictimesIndex::class => 'victimes',
        default => 'pairs',
    };

    return $t->viewData($donnee)->total();
}

it('affiche des compteurs identiques aux listes vers lesquelles ils renvoient (administrateur)', function () {
    foreach ([StatutCas::Ouvert, StatutCas::Ouvert, StatutCas::EnCours, StatutCas::Clos, StatutCas::Transmis] as $s) {
        casDuPair($this->pairA, $s);
    }
    casDuPair($this->pairB, StatutCas::Ouvert);
    casDuPair($this->pairB, StatutCas::EnCours, ['derniere_activite_le' => now()->subDays(45)]);
    casDuPair($this->pairB, StatutCas::Ouvert, ['derniere_activite_le' => now()->subDays(90)]);
    casDuPair($this->pairA, StatutCas::Clos, ['derniere_activite_le' => now()->subDays(90)]); // final : jamais à relancer
    casDuPair($this->pairA, StatutCas::Ouvert)->delete(); // corbeille : exclu de partout

    $kpis = kpisAffiches(actingAs($this->admin)->get('/tableau-de-bord')->assertOk()->getContent());

    expect($kpis)->toHaveKeys(['victimes', 'cas-ouverts', 'cas-en-cours', 'cas-clos', 'a-relancer', 'pairs-actifs']);
    foreach (['victimes', 'cas-ouverts', 'cas-en-cours', 'cas-clos', 'a-relancer', 'pairs-actifs'] as $cle) {
        expect($kpis[$cle][0])->toBe(totalDeLaListe($this->admin, $kpis[$cle][1]), 'compteur « '.$cle.' » différent de sa liste');
    }
    expect($kpis['cas-ouverts'][0])->toBe(4)->and($kpis['cas-en-cours'][0])->toBe(2)->and($kpis['cas-clos'][0])->toBe(2)->and($kpis['a-relancer'][0])->toBe(2);
});

it('affiche au pair seulement SES compteurs, identiques à ses listes, sans total global', function () {
    casDuPair($this->pairA, StatutCas::Ouvert);
    casDuPair($this->pairA, StatutCas::EnCours, ['derniere_activite_le' => now()->subDays(40)]);
    foreach (range(1, 4) as $i) {
        casDuPair($this->pairB, StatutCas::Ouvert);
    }

    $reponse = actingAs($this->pairA)->get('/tableau-de-bord')->assertOk();
    $kpis = kpisAffiches($reponse->getContent());

    foreach (['victimes', 'cas-ouverts', 'cas-en-cours', 'a-relancer'] as $cle) {
        expect($kpis[$cle][0])->toBe(totalDeLaListe($this->pairA, $kpis[$cle][1]), 'compteur « '.$cle.' » différent de sa liste');
    }
    expect($kpis['cas-ouverts'][0])->toBe(1)->and($kpis['a-relancer'][0])->toBe(1)->and($kpis)->not->toHaveKey('pairs-actifs')->not->toHaveKey('demandes');
    $reponse->assertDontSee('Cas par mois')->assertDontSee('Demandes d\'inscription')->assertDontSee('Pairs actifs');
});

it('applique aux compteurs le même périmètre « mineurs » que les listes', function () {
    $victimeMineure = victimePour($this->pairA, ['date_naissance' => now()->subYears(16)->format('Y-m-d'), 'tranche_age' => TrancheAge::De15A17]);
    casPour($this->pairA, [], $victimeMineure);
    casDuPair($this->pairA);

    $sans = kpisAffiches(actingAs($this->pairA)->get('/tableau-de-bord')->getContent());
    $forme = pairFormeMineurs();
    casPour($forme, [], victimePour($forme, ['date_naissance' => now()->subYears(16)->format('Y-m-d'), 'tranche_age' => TrancheAge::De15A17]));
    $avec = kpisAffiches(actingAs($forme)->get('/tableau-de-bord')->getContent());

    expect($sans['cas-ouverts'][0])->toBe(1)->and($sans['victimes'][0])->toBe(1)
        ->and($avec['cas-ouverts'][0])->toBe(1)->and($avec['victimes'][0])->toBe(1)
        ->and(totalDeLaListe($this->pairA, $sans['cas-ouverts'][1]))->toBe(1);
});

it('renvoie des compteurs frais (aucun cache) et suit les écritures immédiatement', function () {
    $avant = app(ServiceTableauDeBord::class)->calculer($this->admin);
    casDuPair($this->pairA);
    $apres = app(ServiceTableauDeBord::class)->calculer($this->admin);

    expect($apres->cas('ouvert'))->toBe($avant->cas('ouvert') + 1);
});

it('ne dépend pas du nombre de cas : même nombre de requêtes avec 3 ou 40 cas', function () {
    $compter = function (User $acteur): int {
        $n = 0;
        DB::listen(function () use (&$n): void {
            $n++;
        });
        app(ServiceTableauDeBord::class)->calculer($acteur);

        return $n;
    };
    casDuPair($this->pairA);
    $compter($this->admin); // échauffement : chargement des rôles et permissions
    $compter($this->pairA);
    $petitAdmin = $compter($this->admin);
    $petitPair = $compter($this->pairA);
    foreach (range(1, 40) as $i) {
        casDuPair($this->pairA, StatutCas::cases()[$i % 8], ['derniere_activite_le' => now()->subDays($i * 3)]);
    }
    expect($compter($this->admin))->toBe($petitAdmin)->and($compter($this->pairA))->toBe($petitPair)
        ->and($petitAdmin)->toBeLessThanOrEqual(16)->and($petitPair)->toBeLessThanOrEqual(14);
});

it('compte les cas clos ce mois-ci à la date de clôture', function () {
    casDuPair($this->pairA, StatutCas::Clos);
    casDuPair($this->pairA, StatutCas::Clos, ['clos_le' => now()->subMonths(3)]);

    $i = app(ServiceTableauDeBord::class)->calculer($this->admin);

    expect($i->cas('clos'))->toBe(2)->and($i->closCeMois)->toBe(1);
});

it('affiche les huit statuts, zéros compris, chacun renvoyant à sa liste', function () {
    casDuPair($this->pairA, StatutCas::Oriente);
    $html = actingAs($this->admin)->get('/tableau-de-bord')->getContent();

    foreach (StatutCas::cases() as $s) {
        expect($html)->toContain('data-statut="'.$s->value.'"')->toContain('statut='.$s->value);
    }
});

it('construit le graphique des cas par mois sur 12 mois, avec zéros, sans les cas supprimés, et son tableau', function () {
    casDuPair($this->pairA, StatutCas::Ouvert, ['date_faits' => now()->format('Y-m-d')]);
    casDuPair($this->pairA, StatutCas::Ouvert, ['date_faits' => now()->format('Y-m-d')]);
    casDuPair($this->pairA, StatutCas::Ouvert, ['date_faits' => now()->subMonths(11)->format('Y-m-d')]);
    casDuPair($this->pairA, StatutCas::Ouvert, ['date_faits' => now()->subMonths(14)->format('Y-m-d')]); // hors fenêtre
    casDuPair($this->pairA, StatutCas::Ouvert, ['date_faits' => now()->format('Y-m-d')])->delete();

    $mois = app(ServiceTableauDeBord::class)->calculer($this->admin)->mois;
    $reponse = actingAs($this->admin)->get('/tableau-de-bord')->assertOk();

    expect($mois['valeurs'])->toHaveCount(12)->and($mois['valeurs'][11])->toBe(2)->and($mois['valeurs'][0])->toBe(1)->and(array_sum($mois['valeurs']))->toBe(3);
    $reponse->assertSee('data-testid="graphique-mois"', false)->assertSee('x-data="graphiqueRapport"', false)
        ->assertSee('data-testid="tableau-mois"', false)->assertSee('Voir les valeurs sous forme de tableau')
        ->assertSee('aria-label="Graphique : cas déclarés par mois', false);
});

it('annonce un graphique vide plutôt qu\'un canevas sans données', function () {
    actingAs($this->admin)->get('/tableau-de-bord')->assertOk()->assertDontSee('data-testid="graphique-mois"', false)->assertSee('Aucun cas sur les 12 derniers mois');
});

it('signale les cas à relancer avec le même seuil que la liste, ou « rien à signaler »', function () {
    actingAs($this->pairA)->get('/tableau-de-bord')->assertSee('Rien à signaler', false);

    $vieux = casDuPair($this->pairA, StatutCas::EnCours, ['derniere_activite_le' => now()->subDays(40)]);
    $html = actingAs($this->pairA)->get('/tableau-de-bord')->getContent();

    expect($html)->toContain('data-alerte="sans-suivi"')->toContain($vieux->numero)->toContain('sans_suivi=30');
});

it('retombe sur 30 jours quand le seuil de rappel n\'est pas filtrable dans la liste', function () {
    config(['besypo.notifications.rappel_cas_jours' => 20]);
    expect(app(ServiceTableauDeBord::class)->seuilRelanceJours())->toBe(30);
    config(['besypo.notifications.rappel_cas_jours' => 15]);
    expect(app(ServiceTableauDeBord::class)->seuilRelanceJours())->toBe(15);
});

it('alerte l\'administrateur sur les demandes de droit échues ou proches et sur les administrateurs sans 2FA', function () {
    $this->seed(ReferentielsSeeder::class);
    DemandeDroit::factory()->create(['recue_le' => now()->subDays(40), 'echeance_le' => now()->subDays(10)->startOfDay()]);
    DemandeDroit::factory()->create(['recue_le' => now()->subDays(25), 'echeance_le' => now()->addDays(5)->startOfDay()]);
    DemandeDroit::factory()->create(['recue_le' => now()->subDays(60), 'echeance_le' => now()->subDays(30)->startOfDay(), 'statut' => StatutDroit::Traitee]);
    $sans = utilisateur(RoleUtilisateur::Admin, ['prenom' => 'Sans', 'nom' => 'Deuxfacteurs']); // admin actif sans 2FA

    $html = actingAs($this->admin)->get('/tableau-de-bord')->getContent();
    $i = app(ServiceTableauDeBord::class)->calculer($this->admin);

    expect($i->demandesDroitsEchues)->toBe(1)->and($i->demandesDroitsProches)->toBe(1)->and($i->adminsSansDoubleFacteur)->toBe(1)
        ->and($html)->toContain('data-alerte="droits-echus"')->toContain('data-alerte="droits-proches"')->toContain('data-alerte="sans-2fa"')
        ->and($html)->not->toContain('Sans Deuxfacteurs')
        ->and($i->adminsSansDoubleFacteurNoms)->toBe([]);

    $super = utilisateur(RoleUtilisateur::SuperAdmin, [], true);
    expect(app(ServiceTableauDeBord::class)->calculer($super)->adminsSansDoubleFacteurNoms)->toBe(['Sans Deuxfacteurs'])
        ->and(actingAs($super)->get('/tableau-de-bord')->getContent())->toContain('Sans Deuxfacteurs');
    $this->assertNotNull($sans);
});

it('ne montre jamais les alertes d\'administration à un pair', function () {
    DemandeDroit::factory()->create(['recue_le' => now()->subDays(40), 'echeance_le' => now()->subDays(10)->startOfDay()]);
    utilisateur(RoleUtilisateur::Admin);

    actingAs($this->pairA)->get('/tableau-de-bord')->assertDontSee('data-alerte="droits-echus"', false)->assertDontSee('data-alerte="sans-2fa"', false);
});

it('liste au pair ses derniers suivis, jamais ceux des autres ni les suivis masqués', function () {
    $mien = casDuPair($this->pairA);
    $autre = casDuPair($this->pairB);
    SuiviCas::factory()->create(['cas_id' => $mien->id, 'auteur_id' => $this->pairA->id]);
    SuiviCas::factory()->create(['cas_id' => $autre->id, 'auteur_id' => $this->pairB->id]);
    $cache = SuiviCas::factory()->create(['cas_id' => $mien->id, 'auteur_id' => $this->pairA->id, 'date_suivi' => now()->addMinute()]);
    $cache->forceFill(['masque' => true, 'motif_masquage' => 'test'])->save();

    $i = app(ServiceTableauDeBord::class)->calculer($this->pairA);

    expect($i->derniersSuivis)->toHaveCount(1)->and($i->derniersSuivis[0]['numero'])->toBe($mien->numero)->and($i->suivisCeMois)->toBe(1);
});

it('donne accès au tableau de bord aux deux rôles et le refuse sans permission', function () {
    actingAs($this->admin)->get('/tableau-de-bord')->assertOk()->assertSee('Nouveau pair')->assertSee('Rapports');
    actingAs($this->admin)->get('/admin/tableau-de-bord')->assertOk()->assertSee('Cas par statut');
    actingAs($this->pairA)->get('/tableau-de-bord')->assertOk()->assertSee('Déclarer un cas');
    actingAs($this->pairA)->get('/admin/tableau-de-bord')->assertForbidden();
    Livewire::actingAs(User::factory()->create())->test(TableauDeBord::class)->assertForbidden();
});

it('actualise les indicateurs à la demande avec une confirmation vocale', function () {
    Livewire::actingAs($this->admin)->test(TableauDeBord::class)->call('actualiser')->assertDispatched('toast');
});

it('garde un seul h1, des régions nommées et un lien par indicateur au nom accessible complet', function () {
    casDuPair($this->pairA);
    $html = actingAs($this->admin)->get('/tableau-de-bord')->getContent();

    expect(substr_count($html, '<h1'))->toBe(1)
        ->and($html)->toContain('aria-labelledby="dsh-kpi"')->toContain('aria-labelledby="dsh-alertes"')
        ->and($html)->toContain('<span class="kpi-title">Cas ouverts</span>');
});

it('confirme que le pair lit /pair/rapports pour SES cas seulement, sans export (décision de l\'utilisateur, D-62)', function () {
    foreach (range(1, 6) as $i) {
        casDuPair($this->pairA);
    }
    foreach (range(1, 9) as $i) {
        casDuPair($this->pairB);
    }

    $reponse = actingAs($this->pairA)->get('/pair/rapports?annee=toutes')->assertOk();

    expect($reponse->getContent())->not->toContain('data-testid="exporter-rapport"')
        ->and($this->pairA->can('rapports.voir'))->toBeTrue()->and($this->pairA->can('rapports.exporter'))->toBeFalse()->and($this->pairA->can('exports.exporter'))->toBeFalse();
    Livewire::actingAs($this->pairA)->test(Index::class)->call('exporter', ['format' => 'csv', 'motDePasse' => MDP_TEST])->assertForbidden();
    actingAs($this->pairA)->get('/admin/rapports')->assertForbidden();
});

it('documente le périmètre du pair sur les rapports dans la matrice des rôles', function () {
    $matrice = (string) file_get_contents(base_path('docs/instructions/ROLES_ET_PERMISSIONS.md'));

    expect($matrice)->toContain('| rapports | S A P* |')->toContain('/pair/rapports')->toContain('jamais d\'export');
});
