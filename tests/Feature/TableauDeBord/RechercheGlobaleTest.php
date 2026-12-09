<?php

declare(strict_types=1);

use App\Domain\Enums\TrancheAge;
use App\Livewire\Partage\RechercheGlobale;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

use function Pest\Laravel\actingAs;

beforeEach(function () {
    $this->admin = admin();
    $this->pairA = pair();
    $this->pairB = pair(['prenom' => 'Zephyrine', 'nom' => 'Rechercheable']);
    RateLimiter::clear('recherche-globale:'.$this->admin->id);
    RateLimiter::clear('recherche-globale:'.$this->pairA->id);
});

it('trouve les cas du pair par numéro ou par code de personne, jamais ceux des autres', function () {
    $mien = casPour($this->pairA);
    $autre = casPour($this->pairB);

    Livewire::actingAs($this->pairA)->test(RechercheGlobale::class)
        ->set('q', $mien->numero)->assertSee($mien->numero)->assertDontSee($autre->numero)
        ->set('q', $mien->victime->code)->assertSee($mien->numero)
        ->set('q', $autre->numero)->assertDontSee($autre->numero)->assertSee('Aucun résultat');
});

it('lui laisse trouver ses personnes par code et par nom exact, pas par fragment', function () {
    $v = victimePour($this->pairA, ['prenom' => 'Mireille', 'nom' => 'Fictivement']);
    victimePour($this->pairB, ['prenom' => 'Mireille', 'nom' => 'Fictivement']);

    $t = Livewire::actingAs($this->pairA)->test(RechercheGlobale::class);
    $t->set('q', 'Mireille Fictivement')->assertSee($v->code)->assertSee('Personnes accompagnées');
    expect(substr_count($t->html(), 'VIC-'))->toBe(1);
    $t->set('q', 'Mirei')->assertSee('Aucun résultat');
});

it('ne propose les pairs qu\'aux administrateurs, avec nom, prénom ou e-mail', function () {
    Livewire::actingAs($this->admin)->test(RechercheGlobale::class)->set('q', 'Zephyrine')->assertSee('Pairs éducateurs')->assertSee('Zephyrine Rechercheable');
    Livewire::actingAs($this->admin)->test(RechercheGlobale::class)->set('q', $this->pairB->email)->assertSee('Zephyrine Rechercheable');
    Livewire::actingAs($this->pairA)->test(RechercheGlobale::class)->set('q', 'Zephyrine')->assertDontSee('Zephyrine')->assertSee('Aucun résultat');
});

it('applique l\'habilitation « mineurs » aux résultats', function () {
    $victime = victimePour($this->pairA, ['date_naissance' => now()->subYears(16)->format('Y-m-d'), 'tranche_age' => TrancheAge::De15A17]);
    $cas = casPour($this->pairA, [], $victime);

    Livewire::actingAs($this->pairA)->test(RechercheGlobale::class)->set('q', $cas->numero)->assertDontSee($cas->numero);
    Livewire::actingAs($this->admin)->test(RechercheGlobale::class)->set('q', $cas->numero)->assertSee($cas->numero);
});

it('exige deux caractères, borne la saisie et neutralise les jokers', function () {
    casPour($this->pairA);
    $t = Livewire::actingAs($this->pairA)->test(RechercheGlobale::class);

    $t->set('q', 'C')->assertSee('Saisissez au moins 2 caractères');
    $t->set('q', '%%')->assertSee('Aucun résultat');
    $t->set('q', '__')->assertSee('Aucun résultat');
    $t->set('q', str_repeat('a', 300))->assertSet('q', str_repeat('a', 60));
});

it('limite à cinq résultats par famille avec un lien vers la liste complète', function () {
    $victime = victimePour($this->pairA);
    foreach (range(1, 7) as $i) {
        casPour($this->pairA, [], $victime);
    }

    $t = Livewire::actingAs($this->pairA)->test(RechercheGlobale::class)->set('q', 'CAS-')->assertSee('Voir tous les résultats');
    expect(substr_count($t->html(), 'href="http://localhost/pair/cas/'))->toBe(5);
});

it('limite le débit à 60 recherches par minute et ne journalise aucun terme', function () {
    casPour($this->pairA);
    $t = Livewire::actingAs($this->pairA)->test(RechercheGlobale::class);
    $avant = Activity::query()->count();

    foreach (range(1, 60) as $i) {
        $t->set('q', 'terme-secret-'.$i);
    }
    $t->set('q', 'terme-secret-61')->assertSee('Trop de recherches');

    expect(Activity::query()->count())->toBe($avant)
        ->and(Activity::query()->where('properties', 'like', '%terme-secret%')->count())->toBe(0);
});

it('est présente dans la barre du haut avec le raccourci annoncé', function () {
    actingAs($this->pairA)->get('/tableau-de-bord')->assertOk()
        ->assertSee('data-testid="ouvrir-recherche"', false)->assertSee('aria-keyshortcuts="/"', false)
        ->assertSee('id="recherche-globale"', false);
});
