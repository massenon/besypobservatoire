<?php

declare(strict_types=1);

use App\Actions\Victimes\ModifierVictime;
use App\Livewire\Victimes\Index;
use App\Models\Victime;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;

it('stocke les champs sensibles chiffrés : valeur illisible en base, recherche exacte par empreinte', function () {
    $pair = pair();
    $v = victimePour($pair, ['prenom' => 'Awa', 'nom' => 'Chiffrée', 'telephone' => '+22997000099', 'email' => 'awa.chiffree@exemple.invalid', 'adresse' => 'Rue fictive 1']);
    $brut = DB::table('victimes')->where('id', $v->id)->first();
    foreach (['prenom', 'nom', 'date_naissance', 'telephone', 'email', 'adresse'] as $champ) {
        expect((string) $brut->{$champ})->not->toContain('Awa')->not->toContain('Chiffrée')->not->toContain('97000099')->not->toContain('exemple.invalid')->not->toContain('Rue fictive');
    }
    expect($brut->nom_hash)->toHaveLength(64)->and($brut->telephone_hash)->toHaveLength(64);
    expect(Victime::query()->avecNom('awa', 'CHIFFREE')->count())->toBe(1)       // insensible à la casse et aux accents
        ->and(Victime::query()->avecNom('Aw', 'Chiffrée')->count())->toBe(0)      // pas de recherche partielle
        ->and(Victime::query()->avecTelephone('+229 97 00 00 99')->count())->toBe(1);

    actingAs($pair);
    Livewire::test(Index::class)->set('recherche', 'Chiffrée Awa')->assertSee($v->code);
    Livewire::test(Index::class)->set('recherche', 'Awa Chiffr')->assertDontSee($v->code);
});

it('n\'écrit aucune identité dans le journal d\'activité', function () {
    $pair = pair();
    $v = victimePour($pair, ['prenom' => 'Zoé', 'nom' => 'Discrète']);
    $v->fill(['ville' => 'Porto-Novo'])->save();
    app(ModifierVictime::class)->handle($v, ['profession' => 'Couturière'], $pair);
    $tout = DB::table('activity_log')->get()->map(fn ($l) => $l->properties.$l->description)->implode('|');
    expect($tout)->not->toContain('Discrète')->not->toContain('Zoé')->not->toContain('Couturière');
    expect(DB::table('activity_log')->where('event', 'victime.modifiee')->value('properties'))->toContain('profession');
});

it('ne déclenche pas de N+1 sur la liste (nombre de requêtes constant)', function () {
    $pair = pair();
    victimePour($pair);
    actingAs($pair);
    DB::enableQueryLog();
    Livewire::test(Index::class);
    $avec1 = count(DB::getQueryLog());

    foreach (range(1, 15) as $i) {
        victimePour($pair, ['telephone' => '+2299700'.str_pad((string) $i, 4, '0', STR_PAD_LEFT)]);
    }
    DB::flushQueryLog();
    Livewire::test(Index::class);
    $avec16 = count(DB::getQueryLog());
    expect($avec16)->toBeLessThanOrEqual($avec1 + 1);
});

it('pagine par 25, trie par colonnes autorisées seulement et ignore un tri forgé', function () {
    $pair = pair();
    foreach (range(1, 27) as $i) {
        victimePour($pair);
    }
    actingAs($pair);
    $t = Livewire::test(Index::class);
    expect($t->viewData('victimes')->count())->toBe(25)->and($t->viewData('victimes')->total())->toBe(27);
    $t->set('tri', 'nom_hash; DROP TABLE victimes')->assertOk();
    expect(Victime::count())->toBe(27);
    $t->call('trier', 'code')->assertSet('tri', 'code')->assertSet('sens', 'asc');
});

it('affiche l\'état vide et la corbeille réservée aux administrateurs', function () {
    actingAs(pair());
    Livewire::test(Index::class)->assertSee('Aucune victime enregistrée')->assertSee('Enregistrer une victime')->set('vue', 'corbeille')->assertSet('vue', 'actives');
    actingAs(admin());
    Livewire::test(Index::class)->set('vue', 'corbeille')->assertSet('vue', 'corbeille')->assertSee('La corbeille est vide');
});
