<?php

declare(strict_types=1);

use App\Actions\Cas\DeclarerCas;
use App\Domain\Enums\MoyenRecueil;
use App\Domain\Enums\StatutCas;
use App\Domain\Exceptions\ActionCasRefusee;
use App\Domain\Exceptions\ActionVictimeRefusee;
use App\Livewire\Cas\Formulaire;
use App\Models\Cas;
use App\Models\CategorieCas;
use App\Models\Victime;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Spatie\Permission\PermissionRegistrar;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

beforeEach(function () {
    $this->pair = pair();
    $this->victime = victimePour($this->pair);
    $this->declarer = app(DeclarerCas::class);
});

it('déclare un cas : numéro CAS-AAAA-NNNNN, statut ouvert, responsable = pair référent, services liés', function () {
    $cas = $this->declarer->handle($this->victime, donneesCas(), servicesCas(2), $this->pair);

    expect($cas->numero)->toMatch('/^CAS-'.now()->format('Y').'-\d{5}$/')
        ->and($cas->statut)->toBe(StatutCas::Ouvert)
        ->and($cas->pair_responsable_id)->toBe($this->pair->id)
        ->and($cas->typesService()->count())->toBe(2)
        ->and($cas->recit)->toContain('Récit synthétique');
    // le récit est illisible en base
    expect(DB::table('cas')->where('id', $cas->id)->value('recit'))->not->toContain('Récit synthétique');
});

it('produit 100 numéros distincts pour 100 créations', function () {
    $numeros = [];
    for ($i = 0; $i < 100; $i++) {
        $numeros[] = $this->declarer->handle($this->victime, donneesCas(), servicesCas(), $this->pair)->numero;
    }
    expect(array_unique($numeros))->toHaveCount(100);
    expect(fn () => DB::table('cas')->insert([...DB::table('cas')->first() ? (array) DB::table('cas')->first() : [], 'id' => null, 'ulid' => str_repeat('Z', 26)]))->toThrow(Exception::class);
});

it('applique RG-021 : service, référentiel actif, date, récit', function () {
    $donnees = donneesCas();
    expect(fn () => $this->declarer->handle($this->victime, $donnees, [], $this->pair))->toThrow(ActionCasRefusee::class);
    expect(fn () => $this->declarer->handle($this->victime, [...$donnees, 'date_faits' => now()->addDay()->format('Y-m-d')], servicesCas(), $this->pair))->toThrow(ActionCasRefusee::class);
    expect(fn () => $this->declarer->handle($this->victime, [...$donnees, 'recit' => '   '], servicesCas(), $this->pair))->toThrow(ActionCasRefusee::class);
    CategorieCas::query()->update(['actif' => false]);
    expect(fn () => $this->declarer->handle($this->victime, $donnees, servicesCas(), $this->pair))->toThrow(ActionCasRefusee::class);
    expect(Cas::count())->toBe(0);
});

it('refuse une victime sans consentement actif, supprimée, ou d\'un autre pair', function () {
    $autre = victimePour(pair());
    expect(fn () => $this->declarer->handle($autre, donneesCas(), servicesCas(), $this->pair))->toThrow(ActionCasRefusee::class);

    $this->victime->forceFill(['consentement_actif' => false])->save();
    expect(fn () => $this->declarer->handle($this->victime, donneesCas(), servicesCas(), $this->pair))->toThrow(ActionCasRefusee::class);

    $this->victime->forceFill(['consentement_actif' => true])->save();
    $this->victime->delete();
    expect(fn () => $this->declarer->handle($this->victime, donneesCas(), servicesCas(), $this->pair))->toThrow(ActionCasRefusee::class);
    expect(Cas::count())->toBe(0);
});

it('exige l\'habilitation pour un dossier de mineur', function () {
    $mineure = victimePour($this->pair, ['date_naissance' => now()->subYears(16)->format('Y-m-d')]);
    expect(fn () => $this->declarer->handle($mineure, donneesCas(), servicesCas(), $this->pair))->toThrow(ActionCasRefusee::class);
    $formee = pairFormeMineurs();
    $v = victimePour($formee, ['date_naissance' => now()->subYears(16)->format('Y-m-d')]);
    expect($this->declarer->handle($v, donneesCas(), servicesCas(), $formee)->exists)->toBeTrue();
});

it('crée la victime et le cas dans une seule transaction (rien si le cas échoue)', function () {
    textesConsentement();
    $donnees = ['prenom' => 'Test', 'nom' => 'Synthetique', 'genre' => 'feminin', 'date_naissance' => '1990-01-01'];
    $consent = ['accorde' => true, 'moyen' => MoyenRecueil::Oral, 'partage' => false, 'sensibles' => false];

    $avant = Victime::count();
    $consentsAvant = DB::table('consentements')->count();
    expect(fn () => $this->declarer->avecNouvelleVictime($donnees, $consent, $this->pair, donneesCas(['recit' => '']), servicesCas(), $this->pair))->toThrow(ActionCasRefusee::class);
    expect(Victime::count())->toBe($avant);

    // échec APRÈS la création de la victime, à l'intérieur de la transaction : la victime doit disparaître aussi
    Cas::creating(fn () => throw new RuntimeException('panne simulée'));
    expect(fn () => $this->declarer->avecNouvelleVictime($donnees, $consent, $this->pair, donneesCas(), servicesCas(), $this->pair))->toThrow(RuntimeException::class);
    expect(Victime::count())->toBe($avant)->and(DB::table('consentements')->count())->toBe($consentsAvant);
    Cas::flushEventListeners();
    Cas::clearBootedModels();
    $cas = $this->declarer->avecNouvelleVictime($donnees, $consent, $this->pair, donneesCas(), servicesCas(), $this->pair);
    expect(Victime::count())->toBe($avant + 1)->and($cas->victime->consentement_actif)->toBeTrue()->and($cas->victime->consentements()->count())->toBe(1);

    $sansConsentement = [...$consent, 'accorde' => false];
    expect(fn () => $this->declarer->avecNouvelleVictime($donnees, $sansConsentement, $this->pair, donneesCas(), servicesCas(), $this->pair))->toThrow(ActionVictimeRefusee::class);
    expect(Victime::count())->toBe($avant + 1)->and(Cas::count())->toBe(1);
});

it('journalise la déclaration sans récit ni identité', function () {
    $cas = $this->declarer->handle($this->victime, donneesCas(), servicesCas(), $this->pair);
    $ligne = DB::table('activity_log')->where('event', 'cas.declare')->latest('id')->first();
    expect($ligne)->not->toBeNull()->and($ligne->log_name)->toBe('cas')->and($ligne->causer_id)->toBe($this->pair->id)
        ->and((string) $ligne->properties)->not->toContain('Récit')->not->toContain($this->victime->nom)->not->toContain($this->victime->prenom);
    expect($cas->numero)->not->toBeEmpty();
});

it('refuse la déclaration à un utilisateur sans permission', function () {
    $this->pair->syncPermissions([]);
    $this->pair->revokePermissionTo('cas.creer');
    $this->pair->syncRoles([]);
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    expect(fn () => $this->declarer->handle($this->victime, donneesCas(), servicesCas(), $this->pair->fresh()))->toThrow(AuthorizationException::class);
});

describe('assistant Livewire', function () {
    it('déclare un cas sur une victime existante en 5 étapes et redirige vers la fiche', function () {
        actingAs($this->pair);
        $d = donneesCas();
        $t = Livewire::test(Formulaire::class)
            ->set('victimeUlid', $this->victime->ulid)->call('suivant')->assertSet('step', 2)
            ->set('form.dateFaits', $d['date_faits'])->set('form.categorieId', (string) $d['categorie_id'])->set('form.typeViolenceId', (string) $d['type_violence_id'])
            ->call('suivant')->assertSet('step', 3)
            ->set('form.services', [(string) servicesCas()[0]])->call('suivant')->assertSet('step', 4)
            ->set('form.recit', 'Récit de test.')->call('suivant')->assertSet('step', 5)
            ->call('enregistrer');
        $cas = Cas::firstOrFail();
        $t->assertRedirect(route('pair.cas.show', $cas->ulid));
        expect($cas->victime_id)->toBe($this->victime->id);
    });

    it('bloque chaque étape invalide avec un message français', function () {
        actingAs($this->pair);
        Livewire::test(Formulaire::class)->call('suivant')->assertHasErrors(['victimeUlid'])
            ->set('victimeUlid', $this->victime->ulid)->call('suivant')
            ->set('form.dateFaits', now()->addDays(2)->format('Y-m-d'))->call('suivant')->assertHasErrors(['form.dateFaits', 'form.categorieId', 'form.typeViolenceId']);
    });

    it('refuse un identifiant de victime forgé hors périmètre', function () {
        $autre = victimePour(pair());
        actingAs($this->pair);
        Livewire::test(Formulaire::class)->set('victimeUlid', $autre->ulid)->call('suivant')->assertHasErrors(['victimeUlid']);
        get(route('pair.cas.creer', ['victime' => $autre->ulid]))->assertNotFound();
        get(route('pair.cas.creer', ['victime' => $this->victime->ulid]))->assertOk()->assertSee('Étape 2');
    });

    it('crée une nouvelle victime et son cas en une opération', function () {
        textesConsentement();
        actingAs($this->pair);
        $d = donneesCas();
        Livewire::test(Formulaire::class)->call('choisirMode', 'nouvelle')
            ->set('victime.prenom', 'Awa')->set('victime.nom', 'Synthetique')->set('victime.dateNaissance', '1991-05-05')
            ->call('suivant')->assertHasErrors(['consent', 'moyen'])
            ->set('consent', true)->set('moyen', 'oral')->call('suivant')->assertSet('step', 2)
            ->set('form.categorieId', (string) $d['categorie_id'])->set('form.typeViolenceId', (string) $d['type_violence_id'])->call('suivant')
            ->set('form.services', [(string) servicesCas()[0]])->call('suivant')
            ->set('form.recit', 'Récit de test.')->call('suivant')->call('enregistrer');
        expect(Cas::count())->toBe(1)->and(Victime::count())->toBe(2);
    });
});
