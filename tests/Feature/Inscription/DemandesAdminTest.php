<?php

declare(strict_types=1);

use App\Actions\Auth\DemandeDejaTraitee;
use App\Actions\Auth\ReautoriserDemandeInscription;
use App\Actions\Auth\TraiterDemandeInscription;
use App\Livewire\Admin\Demandes\Index;
use App\Models\DemandeAcces;
use App\Notifications\InscriptionApprouvee;
use App\Notifications\InscriptionRefusee;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

// Page admin « Demandes d'inscription » : accès, approbation, refus avec motif, journal, notifications.

beforeEach(fn () => Notification::fake());

function verifiee(array $attributs = [])
{
    $user = demandeEnAttente($attributs);
    $user->forceFill(['email_verified_at' => now()])->save();

    return $user->fresh();
}

it('est réservée aux administrateurs : anonyme redirigé, pair en 403', function () {
    $this->get('/admin/demandes-inscription')->assertRedirect('/connexion');
    $this->actingAs(pair())->get('/admin/demandes-inscription')->assertForbidden();
});

it('affiche les demandes à traiter, les compteurs et un état vide', function () {
    $this->actingAs($admin = admin());
    Livewire::test(Index::class)->assertSee('Aucune demande à traiter');

    $user = verifiee(['prenom' => 'Koffi', 'nom' => 'Demandeur']);
    Livewire::test(Index::class)
        ->assertSee('Koffi Demandeur')->assertSee('E-mail vérifié')->assertSee($user->email)
        ->assertSeeInOrder(['À traiter', '1']);
});

it('approuve une demande : compte actif, e-mail, journal, connexion possible', function () {
    $admin = admin();
    $user = verifiee();
    $this->actingAs($admin);

    Livewire::test(Index::class)
        ->call('demander', $user->ulid, 'approuver')->assertSet('cible', $user->ulid)->assertSee('Approuver la demande de')
        ->call('confirmer')->assertSet('cible', null)->assertDispatched('toast');

    $user->refresh();
    expect($user->statut->value)->toBe('actif');
    $demande = DemandeAcces::where('user_id', $user->id)->first();
    expect($demande->decision->value)->toBe('approuvee')->and($demande->decide_par_id)->toBe($admin->id)->and($demande->decide_le)->not->toBeNull();
    Notification::assertSentTo($user, InscriptionApprouvee::class);
    expect(Activity::where('event', 'inscription.approuvee')->count())->toBe(1);

    auth()->logout();
    $user->forceFill(['password' => MDP_TEST])->save();
    $this->post('/connexion', ['email' => $user->email, 'password' => MDP_TEST])->assertRedirect('/tableau-de-bord');
    $this->assertAuthenticatedAs($user);
});

it('refuse avec un motif obligatoire, archive le compte et prévient la personne', function () {
    $admin = admin();
    $user = verifiee();
    $this->actingAs($admin);

    $t = Livewire::test(Index::class)->call('demander', $user->ulid, 'refuser');
    $t->set('motif', '')->call('confirmer')->assertHasErrors('motif')->assertSet('cible', $user->ulid);
    $t->set('motif', 'Non')->call('confirmer')->assertHasErrors('motif');
    $t->set('motif', 'Nous ne vous connaissons pas.')->call('confirmer')->assertHasNoErrors()->assertSet('cible', null);

    $user->refresh();
    expect($user->statut->value)->toBe('archive');
    $demande = DemandeAcces::where('user_id', $user->id)->first();
    expect($demande->decision->value)->toBe('refusee')->and($demande->motif_refus)->toBe('Nous ne vous connaissons pas.');
    Notification::assertSentTo($user, InscriptionRefusee::class);
    expect(Activity::where('event', 'inscription.refusee')->count())->toBe(1);

    $this->post('/deconnexion');
    $this->from('/connexion')->post('/connexion', ['email' => $user->email, 'password' => MDP_TEST])->assertSessionHasErrors('email');
    $this->assertGuest();
});

it('refuse d\'approuver tant que l\'adresse e-mail n\'est pas vérifiée', function () {
    $this->actingAs(admin());
    $user = demandeEnAttente();

    Livewire::test(Index::class)->call('demander', $user->ulid, 'approuver')->call('confirmer')->assertDispatched('toast', type: 'error', message: "L'adresse e-mail du demandeur n'est pas encore vérifiée.");

    expect($user->fresh()->statut->value)->toBe('en_attente');
    Notification::assertNothingSent();
});

it('ne traite pas deux fois la même demande (deux administrateurs simultanés)', function () {
    $user = verifiee();
    $this->actingAs(admin());
    $t = Livewire::test(Index::class)->call('demander', $user->ulid, 'approuver');

    // Un autre administrateur approuve entre-temps.
    app(TraiterDemandeInscription::class)->approuver(DemandeAcces::where('user_id', $user->id)->first(), admin());

    $t->call('confirmer')->assertForbidden();
    Notification::assertSentToTimes($user, InscriptionApprouvee::class, 1);
});

it('refuse l\'action sur une demande déjà traitée côté Action (course sur le verrou)', function () {
    $user = verifiee();
    $a1 = admin();
    $action = app(TraiterDemandeInscription::class);
    $demande = DemandeAcces::where('user_id', $user->id)->first();
    $action->approuver($demande, $a1);

    expect(fn () => $action->refuser($demande, $a1, 'Motif valable'))->toThrow(DemandeDejaTraitee::class);
    expect($user->fresh()->statut->value)->toBe('actif');
});

it('interdit à un administrateur de traiter sa propre demande', function () {
    $admin = admin();
    $demande = new DemandeAcces;
    $demande->forceFill(['user_id' => $admin->id, 'decision' => 'en_attente', 'ip_hash' => str_repeat('b', 64)])->save();

    $this->actingAs($admin);
    Livewire::test(Index::class)->call('demander', $admin->ulid, 'approuver')->assertForbidden();
    // Le Gate::before du super admin ne s'applique pas à un admin simple : la Policy refuse.
    expect($admin->can('traiter', $demande))->toBeFalse();
});

it('refuse l\'accès au composant à un pair, même en forgeant les appels Livewire', function () {
    $user = verifiee();
    $this->actingAs(pair());

    Livewire::test(Index::class)->assertForbidden();
    expect($user->fresh()->statut->value)->toBe('en_attente');
});

it('rejette une action inconnue et une cible inexistante', function () {
    $this->actingAs(admin());

    Livewire::test(Index::class)->call('demander', 'ULIDINCONNU', 'approuver')->assertNotFound();
    $user = verifiee();
    Livewire::test(Index::class)->call('demander', $user->ulid, 'supprimer')->assertStatus(422);
});

it('filtre les demandes traitées et pagine', function () {
    $this->actingAs(admin());
    $traitee = verifiee(['prenom' => 'Traitee']);
    app(TraiterDemandeInscription::class)->approuver(DemandeAcces::where('user_id', $traitee->id)->first(), admin());
    verifiee(['prenom' => 'Enattente']);

    Livewire::test(Index::class)->assertSee('Enattente')->assertDontSee('Traitee')
        ->call('filtrer', 'traitees')->assertSee('Traitee')->assertDontSee('Enattente')
        ->call('filtrer', 'nimporte')->assertSet('filtre', 'en_attente');
});

it('signale les demandes en attente dans la navigation et le tableau de bord admin', function () {
    verifiee();
    $this->actingAs(admin());

    $this->get('/admin/tableau-de-bord')->assertOk()->assertSee("Demandes d'inscription à traiter", false);
    $this->get('/tableau-de-bord')->assertOk()->assertSee('Demandes d\'inscription');
});

it('masque le lien de navigation aux pairs', function () {
    $this->actingAs(pair())->get('/tableau-de-bord')->assertOk()->assertDontSee('Demandes d\'inscription');
});

it('permet à un admin de réautoriser une demande refusée : elle redevient à traiter, le motif reste au journal', function () {
    $admin = admin();
    $user = verifiee();
    $this->actingAs($admin);
    Livewire::test(Index::class)->call('demander', $user->ulid, 'refuser')->set('motif', 'Profil non vérifiable.')->call('confirmer');
    expect($user->fresh()->statut->value)->toBe('archive');

    Livewire::test(Index::class)->set('filtre', 'traitees')->assertSee('Réautoriser la demande')
        ->call('reautoriser', $user->ulid)->assertDispatched('toast');

    $demande = DemandeAcces::where('user_id', $user->id)->first();
    expect($demande->decision->value)->toBe('en_attente')->and($demande->motif_refus)->toBeNull()->and($demande->decide_par_id)->toBeNull()
        ->and($user->fresh()->statut->value)->toBe('en_attente');
    $journal = Activity::where('event', 'inscription.reautorisee')->first();
    expect($journal)->not->toBeNull()->and($journal->properties['ancien_motif'])->toBe('Profil non vérifiable.');

    // La demande peut de nouveau être approuvée, sans aucun accès entre-temps.
    Livewire::test(Index::class)->call('demander', $user->ulid, 'approuver')->call('confirmer');
    expect($user->fresh()->statut->value)->toBe('actif');
});

it('ne réautorise qu\'une demande refusée, jamais pour un pair ni pour sa propre demande', function () {
    $admin = admin();
    $enAttente = verifiee();
    $action = app(ReautoriserDemandeInscription::class);
    $demande = DemandeAcces::where('user_id', $enAttente->id)->first();

    expect(fn () => $action->handle($demande, $admin))->toThrow(InvalidArgumentException::class);
    expect($admin->can('reautoriser', $demande))->toBeFalse(); // pas refusée

    $refusee = verifiee();
    app(TraiterDemandeInscription::class)->refuser(DemandeAcces::where('user_id', $refusee->id)->first(), $admin, 'Motif valable');
    $demandeRefusee = DemandeAcces::where('user_id', $refusee->id)->first();
    expect($admin->can('reautoriser', $demandeRefusee))->toBeTrue();

    $this->actingAs(pair());
    Livewire::test(Index::class)->assertForbidden();
    expect(pair()->can('reautoriser', $demandeRefusee))->toBeFalse();
});
