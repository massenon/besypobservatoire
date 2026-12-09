<?php

declare(strict_types=1);

use App\Livewire\Cas\Fiche;
use App\Livewire\Cas\Formulaire;
use App\Livewire\Cas\Index;
use App\Models\Cas;
use App\Models\PieceJointe;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

/** TS-02 étendu aux cas : IDOR, rôles, mineurs, élévation de privilège. */
beforeEach(function () {
    $this->a = pair();
    $this->b = pair();
    $this->admin = admin();
    $this->cA = casPour($this->a);
    $this->cB = casPour($this->b);
});

it('donne 404 (jamais 403) à un pair qui demande le cas d\'un autre', function () {
    actingAs($this->b);
    get(route('pair.cas.show', $this->cA->ulid))->assertNotFound();
    get(route('pair.cas.modifier', $this->cA->ulid))->assertNotFound();
    get(route('pair.cas.show', 'ZZZZZZZZZZZZZZZZZZZZZZZZZZ'))->assertNotFound();
    get('/pair/cas/'.$this->cA->id)->assertNotFound();
    get(route('pair.cas.show', $this->cB->ulid))->assertOk()->assertSee($this->cB->numero);
});

it('ne liste, ne cherche ni ne filtre jamais les cas d\'un autre pair', function () {
    actingAs($this->b);
    Livewire::test(Index::class)->assertSee($this->cB->numero)->assertDontSee($this->cA->numero);
    Livewire::test(Index::class)->set('recherche', $this->cA->numero)->assertDontSee($this->cA->numero);
    Livewire::test(Index::class)->set('recherche', $this->cA->victime->code)->assertDontSee($this->cA->numero);
    Livewire::test(Index::class)->set('referent', $this->a->ulid)->assertDontSee($this->cA->numero);
});

it('laisse l\'administrateur tout voir et l\'interdit sur la zone pair (et inversement)', function () {
    actingAs($this->admin);
    get(route('admin.cas.show', $this->cA->ulid))->assertOk();
    Livewire::test(Index::class)->assertSee($this->cA->numero)->assertSee($this->cB->numero);
    get(route('pair.cas.index'))->assertForbidden();
    actingAs($this->a);
    get(route('admin.cas.index'))->assertForbidden();
    get(route('admin.cas.show', $this->cA->ulid))->assertForbidden();
});

it('exige l\'authentification', function () {
    get(route('pair.cas.index'))->assertRedirect();
    get(route('pair.cas.show', $this->cA->ulid))->assertRedirect();
});

it('verrouille l\'identifiant et la zone dans les composants', function () {
    actingAs($this->b);
    $t = Livewire::test(Fiche::class, ['cas' => $this->cB->ulid]);
    expect(fn () => $t->set('ulid', $this->cA->ulid))->toThrow(Exception::class);
    expect(fn () => $t->set('zone', 'admin'))->toThrow(Exception::class);
    expect(fn () => $t->set('recitVisible', true))->toThrow(Exception::class);
    Livewire::test(Fiche::class, ['cas' => $this->cA->ulid])->assertNotFound();
    Livewire::test(Formulaire::class, ['cas' => $this->cA->ulid])->assertNotFound();
});

it('refuse à un pair les actions réservées à l\'administrateur, même sur son cas', function () {
    actingAs($this->a);
    Livewire::test(Fiche::class, ['cas' => $this->cA->ulid])->call('executer', 'supprimer', ['motif' => 'x'])->assertForbidden();
    Livewire::test(Fiche::class, ['cas' => $this->cA->ulid])->call('executer', 'restaurer')->assertForbidden();
    Livewire::test(Fiche::class, ['cas' => $this->cA->ulid])->call('ouvrirSignalement')->assertForbidden();
    expect($this->cA->fresh()->trashed())->toBeFalse();
});

it('masque les cas de mineurs à un pair non formé et les ouvre à un pair formé', function () {
    $mineure = victimePour($this->a, ['date_naissance' => now()->subYears(16)->format('Y-m-d')]);
    $cas = casPour($this->a, [], $mineure);
    actingAs($this->a);
    get(route('pair.cas.show', $cas->ulid))->assertNotFound();
    Livewire::test(Index::class)->assertDontSee($cas->numero);
    get(route('pair.cas.creer', ['victime' => $mineure->ulid]))->assertNotFound();

    $formee = pairFormeMineurs();
    $c = casPour($formee, [], victimePour($formee, ['date_naissance' => now()->subYears(16)->format('Y-m-d')]));
    actingAs($formee);
    get(route('pair.cas.show', $c->ulid))->assertOk();
    $ligne = DB::table('activity_log')->where('event', 'cas.consultee')->latest('id')->first();
    expect((string) $ligne->properties)->toContain('mineur');
});

it('tient le périmètre des pièces jointes d\'un cas et refuse le retrait par un autre pair', function () {
    Storage::fake('local');
    $piece = (new PieceJointe)->forceFill([
        'attachable_type' => 'cas', 'attachable_id' => $this->cA->id, 'nom_original' => 'doc.pdf', 'chemin' => 'pieces/cas/test.pdf',
        'mime' => 'application/pdf', 'taille' => 8, 'sha256' => str_repeat('a', 64), 'type' => 'document', 'ajoute_par_id' => $this->admin->id,
    ]);
    $piece->save();
    Storage::disk('local')->put('pieces/cas/test.pdf', '%PDF-1.4');

    actingAs($this->b);
    get(route('pieces.telecharger', $piece->ulid))->assertNotFound();
    actingAs($this->a);
    get(route('pieces.telecharger', $piece->ulid))->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
    // le pair responsable n'a pas ajouté cette pièce : il ne peut pas la retirer
    Livewire::test(Fiche::class, ['cas' => $this->cA->ulid])->call('retirerPieceConfirmee', $piece->ulid)->assertForbidden();
    expect(PieceJointe::count())->toBe(1);
});

it('garde la corbeille invisible d\'un pair', function () {
    $this->cA->delete();
    actingAs($this->a);
    get(route('pair.cas.show', $this->cA->ulid))->assertNotFound();
    Livewire::test(Index::class)->set('statut', 'corbeille')->assertDontSee($this->cA->numero);
    actingAs($this->admin);
    get(route('admin.cas.show', $this->cA->ulid))->assertOk();
    Livewire::test(Index::class)->set('statut', 'corbeille')->assertSee($this->cA->numero);
});

it('n\'a aucune route de modification ni de suppression de suivi', function () {
    $routes = collect(app('router')->getRoutes()->getRoutes())->map(fn ($r) => $r->uri())->filter(fn ($u) => str_contains($u, 'suivi'));
    expect($routes->all())->toBe([]);
    expect(Cas::count())->toBe(2);
});
