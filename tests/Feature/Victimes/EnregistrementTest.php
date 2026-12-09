<?php

declare(strict_types=1);

use App\Livewire\Victimes\Formulaire;
use App\Models\Consentement;
use App\Models\Victime;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;

/** Remplit l'étape 1 et 2 puis arrive à l'étape 3 (consentement). */
function formulaireJusquAuConsentement($test, array $surcharge = [])
{
    $d = array_merge(['prenom' => 'Marie', 'nom' => 'Fictive', 'genre' => 'feminin', 'dateNaissance' => '1990-05-12', 'telephone' => '97000001', 'email' => 'marie@exemple.invalid', 'ville' => 'Cotonou'], $surcharge);
    $test->set('form.prenom', $d['prenom'])->set('form.nom', $d['nom'])->set('form.genre', $d['genre'])->set('form.dateNaissance', $d['dateNaissance'])
        ->call('suivant')->assertHasNoErrors()->assertSet('step', 2)
        ->set('form.telephone', $d['telephone'])->set('form.email', $d['email'])->set('form.ville', $d['ville'])
        ->call('suivant')->assertHasNoErrors()->assertSet('step', 3);

    return $test;
}

it('enregistre une victime avec son consentement et un code anonyme', function () {
    textesConsentement();
    $pair = pair();
    actingAs($pair);

    $t = formulaireJusquAuConsentement(Livewire::test(Formulaire::class));
    $t->set('consent', true)->set('moyen', 'oral')->call('suivant')->assertSet('step', 4)->call('suivant')->assertSet('step', 5)->call('enregistrer');

    $victime = Victime::query()->firstOrFail();
    expect($victime->code)->toMatch('/^VIC-\d{4}-\d{5}$/')
        ->and($victime->pair_referent_id)->toBe($pair->id)
        ->and($victime->consentement_actif)->toBeTrue()
        ->and($victime->telephone)->toBe('+22997000001')
        ->and($victime->tranche_age->value)->toBe('18_plus');
    $c = Consentement::query()->where('victime_id', $victime->id)->firstOrFail();
    expect($c->accorde)->toBeTrue()->and($c->recueilli_par_id)->toBe($pair->id)->and($c->texte->version)->toBe('2026-12-brouillon');
    $t->assertRedirect(route('pair.victimes.show', $victime->ulid));
});

it('refuse sans consentement coché (jamais pré-coché) et n\'enregistre rien', function () {
    textesConsentement();
    actingAs(pair());
    $t = formulaireJusquAuConsentement(Livewire::test(Formulaire::class));
    $t->assertSet('consent', false)->set('moyen', 'oral')->call('suivant')->assertHasErrors(['consent'])->assertSet('step', 3);
    expect(Victime::count())->toBe(0);
    $t->assertSee('Le consentement est obligatoire pour enregistrer cette personne.');
});

it('exige le moyen de recueil et refuse une valeur hors liste', function () {
    textesConsentement();
    actingAs(pair());
    formulaireJusquAuConsentement(Livewire::test(Formulaire::class))->set('consent', true)->set('moyen', 'telepathie')->call('suivant')->assertHasErrors(['moyen']);
});

it('valide l\'identité et le téléphone', function () {
    actingAs(pair());
    Livewire::test(Formulaire::class)->call('suivant')->assertHasErrors(['form.prenom', 'form.nom'])
        ->set('form.prenom', 'A<script>')->set('form.nom', 'Nom')->call('suivant')->assertHasErrors(['form.prenom'])
        ->set('form.prenom', 'Awa')->set('form.dateNaissance', '2999-01-01')->call('suivant')->assertHasErrors(['form.dateNaissance'])
        ->set('form.dateNaissance', '')->call('suivant')->assertSet('step', 2)
        ->set('form.telephone', '12')->call('suivant')->assertHasErrors(['form.telephone']);
});

it('refuse l\'enregistrement d\'un mineur à un pair non formé, l\'accepte pour un pair formé avec représentant légal', function () {
    textesConsentement();
    $naissance = now()->subYears(16)->format('Y-m-d');
    actingAs(pair());
    Livewire::test(Formulaire::class)->set('form.prenom', 'Jeune')->set('form.nom', 'Fictif')->set('form.dateNaissance', $naissance)->call('suivant')->assertHasErrors(['form.dateNaissance']);

    actingAs(pairFormeMineurs());
    $t = Livewire::test(Formulaire::class)->set('form.prenom', 'Jeune')->set('form.nom', 'Fictif')->set('form.dateNaissance', $naissance)
        ->call('suivant')->assertSet('step', 2)->call('suivant')->assertHasErrors(['form.repNom', 'form.repLien'])
        ->set('form.repNom', 'Parent Fictif')->set('form.repLien', 'Parent')->call('suivant')->assertSet('step', 3);
    $t->set('consent', true)->set('moyen', 'ecrit')->set('sensibles', true)->call('suivant')->call('suivant')->call('enregistrer');
    $v = Victime::query()->firstOrFail();
    expect($v->estMineur())->toBeTrue()->and($v->orientation_sexuelle)->toBeNull()->and($v->representant_legal['nom'])->toBe('Parent Fictif');
    expect(Consentement::first()->texte->type->value)->toBe('mineur');
});

it('signale un doublon sans bloquer, et reste neutre hors périmètre', function () {
    textesConsentement();
    $autre = pair();
    victimePour($autre, ['telephone' => '+22997000001', 'email' => 'x@exemple.invalid']);
    $moi = pair();
    victimePour($moi, ['telephone' => '+22997000002', 'email' => 'y@exemple.invalid']);
    actingAs($moi);

    $t = Livewire::test(Formulaire::class)->set('form.prenom', 'Nouvelle')->set('form.nom', 'Fiche')->call('suivant')
        ->set('form.telephone', '97000001')->call('suivant');
    $t->assertSee('Une fiche semble déjà exister')->assertSee('hors de votre périmètre')->assertDontSee('VIC-');

    $t2 = Livewire::test(Formulaire::class)->set('form.prenom', 'Nouvelle')->set('form.nom', 'Fiche')->call('suivant')
        ->set('form.telephone', '97000002')->call('suivant');
    $t2->assertSee('Ouvrir la fiche VIC-');
});

it('refuse les photos quand le paramètre est désactivé', function () {
    textesConsentement();
    actingAs(pair());
    $t = formulaireJusquAuConsentement(Livewire::test(Formulaire::class))->set('consent', true)->set('moyen', 'oral')->call('suivant');
    $t->assertSee('Les photos sont désactivées')->assertDontSee('Photo (facultative)');
});

it('empêche un administrateur de créer sans pair référent', function () {
    textesConsentement();
    actingAs(admin());
    $t = formulaireJusquAuConsentement(Livewire::test(Formulaire::class));
    $t->set('consent', true)->set('moyen', 'oral')->call('suivant')->call('suivant')->call('enregistrer')->assertHasErrors(['referent']);
    expect(Victime::count())->toBe(0);
});
