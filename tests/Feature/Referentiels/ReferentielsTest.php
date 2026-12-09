<?php

declare(strict_types=1);

use App\Livewire\Admin\Referentiels\Index;
use App\Models\Cas;
use App\Models\CategorieCas;
use App\Models\TypeService;
use App\Models\TypeViolence;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

it('réserve les référentiels aux administrateurs', function () {
    get(route('admin.referentiels.index'))->assertRedirect();
    actingAs(pair());
    get(route('admin.referentiels.index'))->assertForbidden();
    actingAs(admin());
    get(route('admin.referentiels.index'))->assertOk()->assertSee('Catégories de cas');
});

it('crée, modifie et désactive un élément avec libellé unique sans tenir compte de la casse', function () {
    actingAs(admin());
    $t = Livewire::test(Index::class)->call('creer')->set('libelle', 'Rejet familial')->call('enregistrer')->assertHasNoErrors();
    $e = CategorieCas::query()->where('libelle', 'Rejet familial')->firstOrFail();
    expect($e->slug)->toBe('rejet-familial')->and($e->actif)->toBeTrue();

    $t->call('creer')->set('libelle', 'REJET FAMILIAL')->call('enregistrer')->assertHasErrors(['libelle'])->assertSee('Ce libellé existe déjà.');
    $t->call('creer')->set('libelle', '   ')->call('enregistrer')->assertHasErrors(['libelle']);

    $t->call('modifier', $e->id)->set('libelle', 'Rejet par la famille')->call('enregistrer')->assertHasNoErrors();
    expect($e->fresh()->libelle)->toBe('Rejet par la famille')->and($e->fresh()->slug)->toBe('rejet-familial'); // slug stable

    $t->call('basculer', $e->id);
    expect($e->fresh()->actif)->toBeFalse();
    expect(CategorieCas::actifs()->pluck('id'))->not->toContain($e->id);
});

it('refuse la suppression d\'un élément utilisé et supprime un élément libre', function () {
    actingAs(admin());
    $utilise = CategorieCas::factory()->create(['libelle' => 'Utilisée']);
    Cas::factory()->create(['categorie_id' => $utilise->id]);
    $libre = CategorieCas::factory()->create(['libelle' => 'Libre']);
    $t = Livewire::test(Index::class);
    $t->call('supprimer', $utilise->id);
    expect(CategorieCas::find($utilise->id))->not->toBeNull();
    $t->assertSee('Utilisé par 1 cas');
    $t->call('supprimer', $libre->id);
    expect(CategorieCas::find($libre->id))->toBeNull();
});

it('gère les trois listes et refuse un type forgé', function () {
    actingAs(admin());
    TypeViolence::factory()->create(['libelle' => 'Violence verbale']);
    TypeService::factory()->create(['libelle' => 'Écoute']);
    Livewire::test(Index::class)->call('choisirType', 'violences')->assertSee('Violence verbale')->call('choisirType', 'services')->assertSee('Écoute')
        ->call('choisirType', '../../etc')->assertSet('type', 'categories');
});

it('réordonne par Monter / Descendre', function () {
    actingAs(admin());
    CategorieCas::query()->delete();
    $a = CategorieCas::factory()->create(['libelle' => 'A', 'ordre' => 1]);
    $b = CategorieCas::factory()->create(['libelle' => 'B', 'ordre' => 2]);
    $c = CategorieCas::factory()->create(['libelle' => 'C', 'ordre' => 3]);
    Livewire::test(Index::class)->call('deplacer', $c->id, 'haut');
    expect(CategorieCas::orderBy('ordre')->pluck('libelle')->all())->toBe(['A', 'C', 'B']);
    Livewire::test(Index::class)->call('deplacer', $a->id, 'haut')->call('deplacer', $b->id, 'bas');
    expect(CategorieCas::orderBy('ordre')->pluck('libelle')->all())->toBe(['A', 'C', 'B']);
});

it('refuse toute action à un pair', function () {
    actingAs(pair());
    Livewire::test(Index::class)->assertForbidden();
});

it('recherche et filtre par statut, avec état vide', function () {
    actingAs(admin());
    CategorieCas::query()->delete();
    CategorieCas::factory()->create(['libelle' => 'Alpha', 'actif' => true]);
    CategorieCas::factory()->create(['libelle' => 'Beta', 'actif' => false]);
    Livewire::test(Index::class)->set('recherche', 'alp')->assertSee('Alpha')->assertDontSee('Beta')
        ->set('recherche', '')->set('statut', 'inactif')->assertSee('Beta')->assertDontSee('Alpha')
        ->set('recherche', 'zzz')->assertSee('Aucun résultat');
});
