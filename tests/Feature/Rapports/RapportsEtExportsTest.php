<?php

declare(strict_types=1);

use App\Domain\Enums\FormatExport;
use App\Domain\Enums\RoleUtilisateur;
use App\Domain\Enums\TypeRapport;
use App\Domain\Exceptions\ExportRefuse;
use App\Livewire\Rapports\Index;
use App\Models\Export;
use App\Models\TypeViolence;
use App\Models\User;
use App\Services\Exports\EcrivainExport;
use App\Services\Exports\SourceExport;
use App\Services\Exports\SourceListeCas;
use App\Services\Exports\SourceListeVictimes;
use App\Services\Rapports\FiltresRapport;
use App\Services\Rapports\ServiceRapports;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

beforeEach(function () {
    $this->pair = pair();
    $this->admin = admin();
    $this->autrePair = pair();
    Storage::fake('local');
    RateLimiter::clear('export:'.$this->admin->id);
});

/** Crée $n cas du pair donné, tous datés de l'année 2025 pour une période fixe. */
function casEn2025(User $pair, int $n, array $attributs = []): void
{
    $victime = victimePour($pair);
    for ($i = 0; $i < $n; $i++) {
        casPour($pair, $attributs + ['date_faits' => '2025-03-10'], $victime);
    }
}

function tableauPour(User $acteur, TypeRapport $type, array $filtres = ['annee' => 2025]): array
{
    $t = app(ServiceRapports::class)->calculer($type, $acteur, FiltresRapport::depuis($filtres));

    return array_combine(array_column($t->lignes, 'libelle'), array_column($t->lignes, 'valeurs')) + ['__totaux' => $t->totaux];
}

it('limite un pair à ses propres cas et à ses seuls effectifs', function () {
    casEn2025($this->pair, 6);
    casEn2025($this->autrePair, 9);

    $admin = tableauPour($this->admin, TypeRapport::Violence);
    $pair = tableauPour($this->pair, TypeRapport::Violence);

    expect($admin['__totaux'][0])->toBe(15)->and($pair['__totaux'][0])->toBe(6);
});

it('masque les effectifs inférieurs au seuil pour un pair mais pas pour un administrateur', function () {
    casEn2025($this->pair, 3); // type de violence 1 : 3 cas, sous le seuil de 5
    $autre = TypeViolence::query()->orderByDesc('id')->first();
    casEn2025($this->pair, 7, ['type_violence_id' => $autre->id]);

    $t = app(ServiceRapports::class)->calculer(TypeRapport::Violence, $this->pair, FiltresRapport::depuis(['annee' => 2025]));
    $a = app(ServiceRapports::class)->calculer(TypeRapport::Violence, $this->admin, FiltresRapport::depuis(['annee' => 2025]));

    $premier = TypeViolence::query()->orderBy('ordre')->orderBy('libelle')->first()->libelle;
    $ligne = fn ($tab, $lib) => collect($tab->lignes)->firstWhere('libelle', $lib);
    expect($ligne($t, $premier)['valeurs'][0])->toBeNull()
        ->and($ligne($a, $premier)['valeurs'][0])->toBe(3)
        ->and($t->masque)->toBeTrue()->and($a->masque)->toBeFalse();
    // Masquage complémentaire : un seul effectif masqué, le total est affiché => le plus petit effectif visible est aussi masqué.
    expect($ligne($t, $autre->libelle)['valeurs'][0])->toBeNull()
        ->and($t->afficher(null))->toBe('< 5');
});

it('applique le seuil dans la page et affiche « < 5 »', function () {
    casEn2025($this->pair, 2);
    actingAs($this->pair);
    Livewire::test(Index::class)->set('annee', '2025')->call('choisirOnglet', 'violence')->assertSee('< 5')->assertDontSee('Exporter');
});

it('refuse la page des rapports à un compte sans permission et exporte seulement avec permission', function () {
    actingAs($this->admin);
    get(route('admin.rapports.index'))->assertOk()->assertSee('Rapports');
    actingAs($this->pair);
    get(route('pair.rapports.index'))->assertOk();
    get(route('admin.rapports.index'))->assertForbidden();
    expect($this->pair->can('rapports.exporter'))->toBeFalse();
    Livewire::test(Index::class)->call('exporter', ['format' => 'csv', 'motDePasse' => MDP_TEST])->assertForbidden();
});

it('refuse l\'export avec un mauvais mot de passe : aucun fichier, aucune ligne, échec journalisé', function () {
    casEn2025($this->pair, 6);
    actingAs($this->admin);
    Livewire::test(Index::class)->call('exporter', ['format' => 'csv', 'motDePasse' => 'mauvais'])->assertDispatched('toast');
    expect(Export::query()->count())->toBe(0)->and(Storage::disk('local')->allFiles('exports'))->toBe([]);
    expect(Activity::query()->where('event', 'export.mot_de_passe_echec')->exists())->toBeTrue();
});

it('exporte en CSV, XLSX et PDF : fichier privé, trace journalisée sans contenu, URL signée à usage unique', function (string $format, string $debut) {
    casEn2025($this->pair, 6);
    actingAs($this->admin);
    $t = Livewire::test(Index::class)->set('annee', '2025')->call('choisirOnglet', 'violence')
        ->call('exporter', ['format' => $format, 'motDePasse' => MDP_TEST])->assertDispatched('telecharger');
    $export = Export::query()->firstOrFail();
    expect($export->rapport)->toBe('rapport.violence')->and($export->format->value)->toBe($format)->and($export->lignes)->toBeGreaterThan(0)
        ->and($export->chemin)->toStartWith('exports/')->and($export->expire_le->isFuture())->toBeTrue();
    Storage::disk('local')->assertExists($export->chemin);
    $journal = Activity::query()->where('event', 'export.cree')->firstOrFail();
    expect($journal->properties['format'])->toBe($format)->and((string) $journal->properties)->not->toContain('récit');

    $url = $t->effects['dispatches'][0]['params']['url'] ?? null;
    expect($url)->toContain('/exports/'.$export->ulid)->and($url)->toContain('signature=');
    $reponse = get($url)->assertOk();
    expect($reponse->headers->get('Cache-Control'))->toContain('no-store');
    expect(file_get_contents($reponse->baseResponse->getFile()->getPathname()) ?: '')->toStartWith($debut);
    // usage unique : second téléchargement refusé, fichier supprimé
    get($url)->assertNotFound();
    expect($export->fresh()->chemin)->toBeNull()->and($export->fresh()->telecharge_le)->not->toBeNull();
})->with([['csv', "\xEF\xBB\xBF"], ['xlsx', 'PK'], ['pdf', '%PDF']]);

it('refuse une URL non signée, un export d\'autrui et un export expiré', function () {
    casEn2025($this->pair, 6);
    actingAs($this->admin);
    $t = Livewire::test(Index::class)->set('annee', '2025')->call('exporter', ['format' => 'csv', 'motDePasse' => MDP_TEST]);
    $export = Export::query()->firstOrFail();
    get('/exports/'.$export->ulid)->assertForbidden();

    $url = $t->effects['dispatches'][0]['params']['url'];
    $autre = admin();
    actingAs($autre);
    get($url)->assertNotFound();

    actingAs($this->admin);
    $export->forceFill(['expire_le' => now()->subMinute()])->save();
    get($url)->assertNotFound();
    $this->artisan('besypo:purger-exports')->assertSuccessful();
    expect($export->fresh()->chemin)->toBeNull();
});

it('limite à 6 exports par minute', function () {
    casEn2025($this->pair, 6);
    actingAs($this->admin);
    $t = Livewire::test(Index::class)->set('annee', '2025');
    for ($i = 0; $i < 6; $i++) {
        $t->call('exporter', ['format' => 'csv', 'motDePasse' => MDP_TEST]);
    }
    expect(Export::query()->count())->toBe(6);
    $t->call('exporter', ['format' => 'csv', 'motDePasse' => MDP_TEST]);
    expect(Export::query()->count())->toBe(6);
});

it('neutralise les formules dans les cellules (injection de formule)', function () {
    expect(EcrivainExport::neutraliser('=SOMME(A1)'))->toBe("'=SOMME(A1)")
        ->and(EcrivainExport::neutraliser('@cmd'))->toBe("'@cmd")
        ->and(EcrivainExport::neutraliser('-1+1'))->toBe("'-1+1")
        ->and(EcrivainExport::neutraliser('Normal'))->toBe('Normal')
        ->and(EcrivainExport::neutraliser(12))->toBe(12);
});

it('n\'exporte ni récit, ni nom, ni coordonnée dans les listes ; données sensibles seulement avec permission', function () {
    $victime = victimePour($this->pair, ['prenom' => 'Prénom', 'nom' => 'Secret', 'telephone' => '+22900000000', 'orientation_sexuelle' => 'ORIENTATION-TEST']);
    casPour($this->pair, ['recit' => 'RECIT-CONFIDENTIEL-TEST'], $victime);

    $texte = '';
    foreach ([new SourceListeCas($this->admin), new SourceListeVictimes($this->admin, true)] as $source) {
        $texte .= json_encode([$source->colonnes(), iterator_to_array($source->lignes(), false)], JSON_UNESCAPED_UNICODE);
    }
    expect($texte)->not->toContain('RECIT-CONFIDENTIEL-TEST')->not->toContain('Secret')->not->toContain('+22900000000')->not->toContain('ORIENTATION-TEST');

    $superAdmin = utilisateur(RoleUtilisateur::SuperAdmin, [], true);
    $avec = json_encode(iterator_to_array((new SourceListeVictimes($superAdmin, true))->lignes(), false), JSON_UNESCAPED_UNICODE);
    expect($avec)->toContain('ORIENTATION-TEST');
});

it('écrit 50 000 lignes en flux avec une mémoire bornée', function (string $format) {
    $source = new class implements SourceExport
    {
        public function code(): string
        {
            return 'test.flux';
        }

        public function titre(): string
        {
            return 'Flux';
        }

        public function perimetre(): string
        {
            return 'test';
        }

        public function colonnes(): array
        {
            return ['Numéro', 'Libellé', 'Valeur'];
        }

        public function lignes(): iterable
        {
            for ($i = 1; $i <= 50000; $i++) {
                yield ['CAS-'.$i, 'Ligne de test numéro '.$i, $i];
            }
        }

        public function formats(): array
        {
            return [FormatExport::Csv, FormatExport::Xlsx];
        }

        public function notes(): array
        {
            return [];
        }

        public function filtres(): array
        {
            return [];
        }
    };
    $chemin = tempnam(sys_get_temp_dir(), 'exp');
    gc_collect_cycles();
    $avant = memory_get_usage();
    $n = app(EcrivainExport::class)->ecrire($source, FormatExport::from($format), $chemin);
    $apres = memory_get_peak_usage() - $avant;
    expect($n)->toBe(50000)->and(filesize($chemin))->toBeGreaterThan(500000)->and($apres)->toBeLessThan(40 * 1024 * 1024);
    @unlink($chemin);
})->with(['csv', 'xlsx']);

it('refuse un PDF trop long pour un tableau', function () {
    $source = new class implements SourceExport
    {
        public function code(): string
        {
            return 'test.pdf';
        }

        public function titre(): string
        {
            return 'Long';
        }

        public function perimetre(): string
        {
            return 'test';
        }

        public function colonnes(): array
        {
            return ['A'];
        }

        public function lignes(): iterable
        {
            for ($i = 0; $i < 600; $i++) {
                yield ['x'.$i];
            }
        }

        public function formats(): array
        {
            return FormatExport::cases();
        }

        public function notes(): array
        {
            return [];
        }

        public function filtres(): array
        {
            return [];
        }
    };
    expect(fn () => app(EcrivainExport::class)->ecrire($source, FormatExport::Pdf, tempnam(sys_get_temp_dir(), 'pdf')))->toThrow(ExportRefuse::class);
});

it('n\'a pas de requête par ligne : les rapports coûtent un nombre borné de requêtes', function () {
    casEn2025($this->pair, 10);
    actingAs($this->admin);
    foreach (TypeRapport::cases() as $type) {
        DB::flushQueryLog();
        DB::enableQueryLog();
        app(ServiceRapports::class)->calculer($type, $this->admin, FiltresRapport::depuis(['annee' => 2025]));
        expect(count(DB::getQueryLog()))->toBeLessThan(15);
        DB::disableQueryLog();
    }
});

it('exporte les listes de cas, de personnes et de pairs avec la permission, jamais sans', function (string $composant, string $code) {
    casEn2025($this->pair, 2);
    actingAs($this->admin);
    Livewire::test($composant)->call('exporter', ['format' => 'csv', 'motDePasse' => MDP_TEST])->assertDispatched('telecharger');
    expect(Export::query()->where('rapport', $code)->count())->toBe(1);
    actingAs($this->pair);
    if ($code !== 'liste.pairs') { // l'écran des pairs est déjà fermé au pair (403 au chargement)
        Livewire::test($composant)->call('exporter', ['format' => 'csv', 'motDePasse' => MDP_TEST])->assertForbidden();
    }
    expect($this->pair->can(str_replace('liste.', '', $code) === 'victimes' ? 'victimes.exporter' : str_replace('liste.', '', $code).'.exporter'))->toBeFalse();
})->with([[App\Livewire\Cas\Index::class, 'liste.cas'], [App\Livewire\Victimes\Index::class, 'liste.victimes'], [App\Livewire\Admin\Pairs\Index::class, 'liste.pairs']]);
