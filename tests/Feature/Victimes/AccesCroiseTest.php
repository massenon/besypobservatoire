<?php

declare(strict_types=1);

use App\Livewire\Victimes\Fiche;
use App\Livewire\Victimes\Formulaire;
use App\Livewire\Victimes\Index;
use App\Models\PieceJointe;
use App\Models\Victime;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

/** TS-02 : IDOR sur les victimes (pair A, pair B, admin). */
beforeEach(function () {
    $this->a = pair();
    $this->b = pair();
    $this->admin = admin();
    $this->vA = victimePour($this->a);
    $this->vB = victimePour($this->b);
});

it('donne 404 (et non 403) à un pair qui demande la fiche, la modification ou une action sur la victime d\'un autre', function () {
    actingAs($this->b);
    get(route('pair.victimes.show', $this->vA->ulid))->assertNotFound();
    get(route('pair.victimes.modifier', $this->vA->ulid))->assertNotFound();
    get(route('pair.victimes.show', 'ZZZZZZZZZZZZZZZZZZZZZZZZZZ'))->assertNotFound();
    get('/pair/victimes/'.$this->vA->id)->assertNotFound(); // énumération d'identifiants numériques
    get(route('pair.victimes.show', $this->vB->ulid))->assertOk();
});

it('ne liste jamais les victimes d\'un autre pair', function () {
    actingAs($this->b);
    Livewire::test(Index::class)->assertSee($this->vB->code)->assertDontSee($this->vA->code);
    Livewire::test(Index::class)->set('recherche', $this->vA->code)->assertDontSee($this->vA->code);
    Livewire::test(Index::class)->set('recherche', $this->vA->prenom.' '.$this->vA->nom)->assertDontSee($this->vA->code);
});

it('laisse l\'administrateur tout voir', function () {
    actingAs($this->admin);
    get(route('admin.victimes.show', $this->vA->ulid))->assertOk();
    Livewire::test(Index::class)->assertSee($this->vA->code)->assertSee($this->vB->code);
});

it('interdit l\'accès croisé entre les zones (pair sur /admin, admin sur /pair)', function () {
    actingAs($this->a);
    get(route('admin.victimes.index'))->assertForbidden();
    actingAs($this->admin);
    get(route('pair.victimes.index'))->assertForbidden();
});

it('exige l\'authentification', function () {
    get(route('pair.victimes.index'))->assertRedirect();
    get(route('pieces.telecharger', 'ZZZZZZZZZZZZZZZZZZZZZZZZZZ'))->assertRedirect();
});

it('verrouille l\'identifiant de la fiche : un ID forgé dans une action Livewire est refusé', function () {
    actingAs($this->b);
    $t = Livewire::test(Fiche::class, ['victime' => $this->vB->ulid]);
    expect(fn () => $t->set('ulid', $this->vA->ulid))->toThrow(Exception::class);
    expect(fn () => $t->set('zone', 'admin'))->toThrow(Exception::class);
    Livewire::test(Fiche::class, ['victime' => $this->vA->ulid])->assertNotFound();
});

it('refuse les actions d\'un pair sur les fonctions réservées à l\'administrateur', function () {
    actingAs($this->a);
    Livewire::test(Fiche::class, ['victime' => $this->vA->ulid])->call('executer', 'supprimer', ['motif' => 'x', 'mot' => $this->vA->code, 'motDePasse' => MDP_TEST])->assertForbidden();
    Livewire::test(Fiche::class, ['victime' => $this->vA->ulid])->call('executer', 'changer-referent', ['cible' => $this->b->ulid])->assertForbidden();
    Livewire::test(Fiche::class, ['victime' => $this->vA->ulid])->call('executer', 'restaurer')->assertForbidden();
    expect($this->vA->fresh()->trashed())->toBeFalse()->and($this->vA->fresh()->pair_referent_id)->toBe($this->a->id);
});

it('masque les dossiers de mineurs à un pair non formé, même référent, et les ouvre à un pair formé', function () {
    $mineure = victimePour($this->a, ['date_naissance' => now()->subYears(16)->format('Y-m-d')]);
    expect($mineure->estMineur())->toBeTrue();
    actingAs($this->a);
    get(route('pair.victimes.show', $mineure->ulid))->assertNotFound();
    Livewire::test(Index::class)->assertDontSee($mineure->code);

    $formee = pairFormeMineurs();
    $v = victimePour($formee, ['date_naissance' => now()->subYears(16)->format('Y-m-d')]);
    actingAs($formee);
    get(route('pair.victimes.show', $v->ulid))->assertOk();
    // dans la liste : initiales seulement, pas le nom complet
    Livewire::test(Index::class)->assertSee($v->code)->assertSee($v->initiales())->assertDontSee($v->nomComplet());
});

it('tient le périmètre pour les pièces jointes : 404 pour un autre pair, jamais d\'URL directe vers le stockage', function () {
    Storage::fake('local');
    $piece = (new PieceJointe)->forceFill([
        'attachable_type' => 'victime', 'attachable_id' => $this->vA->id, 'nom_original' => 'doc.pdf', 'chemin' => 'pieces/victime/test.pdf',
        'mime' => 'application/pdf', 'taille' => 8, 'sha256' => str_repeat('a', 64), 'type' => 'document',
    ]);
    $piece->save();
    Storage::disk('local')->put('pieces/victime/test.pdf', '%PDF-1.4');

    actingAs($this->b);
    get(route('pieces.telecharger', $piece->ulid))->assertNotFound();
    actingAs($this->a);
    get(route('pieces.telecharger', $piece->ulid))->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff')->assertHeader('Content-Type', 'application/pdf');
    actingAs($this->admin);
    get(route('pieces.telecharger', $piece->ulid))->assertOk();
    get('/storage/pieces/victime/test.pdf')->assertNotFound();
});

it('journalise l\'ouverture d\'une fiche sans y mettre d\'identité', function () {
    actingAs($this->a);
    Livewire::test(Fiche::class, ['victime' => $this->vA->ulid]);
    $ligne = DB::table('activity_log')->where('event', 'victime.consultee')->latest('id')->first();
    expect($ligne)->not->toBeNull()->and($ligne->log_name)->toBe('acces')->and($ligne->causer_id)->toBe($this->a->id)
        ->and((string) $ligne->properties)->not->toContain($this->vA->nom)->not->toContain($this->vA->prenom);
});

it('interdit la modification d\'une fiche hors périmètre par un composant forgé', function () {
    actingAs($this->b);
    Livewire::test(Formulaire::class, ['victime' => $this->vA->ulid])->assertNotFound();
    expect(Victime::query()->visiblePar($this->b)->pluck('id')->all())->toBe([$this->vB->id]);
});
