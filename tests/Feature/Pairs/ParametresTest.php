<?php

declare(strict_types=1);

use App\Livewire\Admin\Parametres\Index;
use App\Models\User;
use App\Services\Parametres\Parametres;
use App\Services\Securite\PolitiqueSession;
use Database\Seeders\ParametresSeeder;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

// EX-PAR-01, 02, 04 : paramètres de l'organisation et de la sécurité.

beforeEach(fn () => $this->seed(ParametresSeeder::class));

it('enregistre les paramètres de l\'organisation, journalisés (clés seulement) et mis en cache invalidé', function () {
    $this->actingAs(admin());
    Livewire::test(Index::class)
        ->assertSet('nomOrganisation', 'BESYP (Bénin Synergies PLUS)')
        ->set('nomOrganisation', 'BESYP Test')->set('nomSite', 'Observatoire')->set('emailContact', 'contact@besypo.invalid')->set('telephone', '+229 97 00 00 05')->set('siteWeb', 'https://besypo.invalid')
        ->call('enregistrerOrganisation')->assertHasNoErrors()->assertDispatched('toast', type: 'success');

    $p = app(Parametres::class);
    expect($p->texte('organisation.nom'))->toBe('BESYP Test')->and($p->texte('organisation.telephone'))->toBe('+22997000005');
    $log = Activity::where('event', 'parametres.organisation_modifies')->firstOrFail();
    expect(json_encode($log->properties))->toContain('organisation.nom')->not->toContain('BESYP Test');
});

it('valide et borne les valeurs', function () {
    $this->actingAs(admin());
    Livewire::test(Index::class)->set('nomOrganisation', '')->set('emailContact', 'x')->set('siteWeb', 'javascript:alert(1)')->set('telephone', '12')
        ->call('enregistrerOrganisation')->assertHasErrors(['nomOrganisation', 'emailContact', 'siteWeb', 'telephone']);
    Livewire::test(Index::class)->set('inactiviteAdmin', 1)->set('inactivitePair', 500)->set('tentativesMax', 0)->set('seuilConfidentialite', 1)->set('doubleFacteurPairs', 'jamais')
        ->call('enregistrerSecurite')->assertHasErrors(['inactiviteAdmin', 'inactivitePair', 'tentativesMax', 'seuilConfidentialite', 'doubleFacteurPairs']);
    Livewire::test(Index::class)->set('inactiviteAdmin', 'abc')->call('enregistrerSecurite')->assertHasErrors('inactiviteAdmin');
});

it('applique les réglages de sécurité sans redéploiement', function () {
    $this->actingAs($admin = admin());
    $pair = pair();
    expect(app(PolitiqueSession::class)->delaiVerrouillage($pair))->toBe(900)->and($pair->doitActiverDoubleFacteur())->toBeFalse();

    Livewire::test(Index::class)->call('choisirOnglet', 'securite')
        ->set('inactiviteAdmin', 20)->set('inactivitePair', 30)->set('tentativesMax', 4)->set('doubleFacteurPairs', 'obligatoire')->set('seuilConfidentialite', 8)->set('photosAutorisees', true)
        ->call('enregistrerSecurite')->assertHasNoErrors();

    $politique = app(PolitiqueSession::class);
    expect($politique->delaiVerrouillage($pair))->toBe(1800)->and($politique->delaiVerrouillage($admin))->toBe(1200)
        ->and($politique->delaiExpiration($pair))->toBeGreaterThanOrEqual(1800 + 600)
        ->and(User::find($pair->id)->doitActiverDoubleFacteur())->toBeTrue()
        ->and(app(Parametres::class)->entier('export.seuil_confidentialite'))->toBe(8)
        ->and(app(Parametres::class)->booleen('securite.photos_autorisees'))->toBeTrue();
    expect(Activity::where('event', 'parametres.securite_modifies')->count())->toBe(1);
});

it('applique le nombre d\'échecs avant blocage configuré', function () {
    $this->actingAs(admin());
    Livewire::test(Index::class)->set('tentativesMax', 3)->call('enregistrerSecurite')->assertHasNoErrors();
    auth()->logout();
    $p = pair();
    foreach (range(1, 3) as $i) {
        $this->post('/connexion', ['email' => $p->email, 'password' => 'faux-'.$i]);
    }
    expect($p->fresh()->verrouille_jusqua)->not->toBeNull();
});

it('un pair obligé à la 2FA est redirigé vers l\'activation', function () {
    $this->actingAs(admin());
    Livewire::test(Index::class)->set('doubleFacteurPairs', 'obligatoire')->call('enregistrerSecurite');
    auth()->logout();
    $this->actingAs(pair())->get('/tableau-de-bord')->assertRedirect('/profil/securite');
});

it('refuse l\'enregistrement à un compte sans permission de modification', function () {
    $this->actingAs(pair());
    Livewire::test(Index::class)->assertForbidden();
});
