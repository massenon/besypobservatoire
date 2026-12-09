<?php

declare(strict_types=1);

use App\Actions\Pairs\EnregistrerFormationMineurs;
use App\Domain\Enums\StatutUtilisateur;
use App\Livewire\Admin\Pairs\Fiche;
use App\Livewire\Admin\Pairs\Formulaire;
use App\Livewire\Admin\Pairs\Index;
use App\Models\Cas;
use App\Models\User;
use App\Models\Victime;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

// Sécurité : rôles, élévation de privilège, IDOR, mineurs, actions sensibles.

it('refuse tout composant de gestion à un pair, même en appelant les actions directement', function () {
    $cible = pair();
    $this->actingAs(pair());

    Livewire::test(Index::class)->assertForbidden();
    Livewire::test(Formulaire::class)->assertForbidden();
    Livewire::test(Fiche::class, ['pair' => $cible->ulid])->assertForbidden();
});

it('refuse les actions Livewire sur un compte qui n\'est pas un pair (élévation de privilège)', function () {
    $admin = admin();
    $autreAdmin = admin();
    $this->actingAs($admin);

    Livewire::test(Fiche::class, ['pair' => $autreAdmin->ulid])->assertNotFound();
    Livewire::test(Formulaire::class, ['pair' => $autreAdmin->ulid])->assertNotFound();
    expect($autreAdmin->fresh()->statut)->toBe(StatutUtilisateur::Actif);
});

it('verrouille l\'identifiant de la fiche : impossible de le remplacer côté client', function () {
    $this->actingAs(admin());
    $a = pair();
    $b = pair();
    $t = Livewire::test(Fiche::class, ['pair' => $a->ulid]);
    expect(fn () => $t->set('ulid', $b->ulid))->toThrow('Cannot update locked property');
    expect(fn () => $t->set('action', 'archiver'))->toThrow('Cannot update locked property');
});

it('ne laisse pas un administrateur agir sur son propre compte ni passer par le rôle', function () {
    $admin = admin();
    $this->actingAs($admin);
    expect($admin->can('suspendre', $admin))->toBeFalse()->and($admin->can('update', $admin))->toBeFalse()->and($admin->can('archiver', $admin))->toBeFalse();
    expect(auth()->user()->can('view', $admin))->toBeFalse();
});

it('respecte la matrice de la policy selon le statut', function () {
    $admin = admin();
    $actif = pair();
    $suspendu = pair(['statut' => StatutUtilisateur::Suspendu]);
    $archive = pair(['statut' => StatutUtilisateur::Archive]);
    $invite = User::factory()->statut(StatutUtilisateur::EnAttente)->create(['password' => null]);
    $invite->assignRole('pair');

    expect($admin->can('suspendre', $actif))->toBeTrue()->and($admin->can('suspendre', $suspendu))->toBeFalse()
        ->and($admin->can('reactiver', $suspendu))->toBeTrue()->and($admin->can('reactiver', $actif))->toBeFalse()
        ->and($admin->can('archiver', $actif))->toBeTrue()->and($admin->can('archiver', $archive))->toBeFalse()->and($admin->can('archiver', $invite))->toBeTrue()
        ->and($admin->can('restaurer', $archive))->toBeTrue()->and($admin->can('restaurer', $actif))->toBeFalse()
        ->and($admin->can('renvoyerInvitation', $invite))->toBeTrue()->and($admin->can('renvoyerInvitation', $actif))->toBeFalse()
        ->and($admin->can('reaffecter', $invite))->toBeFalse()->and($admin->can('reaffecter', $actif))->toBeTrue()
        ->and($admin->can('reinitialiserDoubleFacteur', $actif))->toBeFalse();
    // Un pair ne peut rien gérer (aucune permission pairs.*).
    expect($actif->can('viewAny', User::class))->toBeFalse()->and($actif->can('suspendre', $suspendu))->toBeFalse()->and($actif->can('create', User::class))->toBeFalse();
});

it('réinitialise la 2FA seulement avec le mot de passe de l\'administrateur, avec limitation d\'essais', function () {
    $admin = admin();
    $this->actingAs($admin);
    $p = pair();
    $p->forceFill(['two_factor_secret' => encrypt('JBSWY3DPEHPK3PXP'), 'two_factor_confirmed_at' => now(), 'two_factor_recovery_codes' => encrypt('[]')])->save();
    RateLimiter::clear('confirmation-2fa:'.$admin->id);

    $t = Livewire::test(Fiche::class, ['pair' => $p->ulid])->call('demander', 'reinitialiser-2fa')->assertSee('Votre mot de passe');
    $t->set('motDePasse', '')->call('confirmer')->assertHasErrors('motDePasse');
    $t->set('motDePasse', 'mauvais')->call('confirmer')->assertHasErrors('motDePasse');
    expect($p->fresh()->aDoubleFacteur())->toBeTrue();

    $t->set('motDePasse', MDP_TEST)->call('confirmer')->assertHasNoErrors();
    expect($p->fresh()->aDoubleFacteur())->toBeFalse()->and($p->fresh()->two_factor_secret)->toBeNull();
    expect(Activity::where('event', 'pair.double_facteur_reinitialise')->count())->toBe(1);
});

it('bloque la confirmation du mot de passe après 5 échecs', function () {
    $admin = admin();
    $this->actingAs($admin);
    $p = pair();
    $p->forceFill(['two_factor_secret' => encrypt('JBSWY3DPEHPK3PXP'), 'two_factor_confirmed_at' => now()])->save();
    RateLimiter::clear('confirmation-2fa:'.$admin->id);

    $t = Livewire::test(Fiche::class, ['pair' => $p->ulid]);
    foreach (range(1, 5) as $i) {
        $t->call('executer', 'reinitialiser-2fa', ['motDePasse' => 'faux-'.$i]);
    }
    $t->call('executer', 'reinitialiser-2fa', ['motDePasse' => MDP_TEST])->assertDispatched('toast', type: 'error', message: "Trop d'essais. Réessayez dans quelques minutes.");
    expect($p->fresh()->aDoubleFacteur())->toBeTrue();
});

it('gère l\'habilitation « mineurs » : sans elle, aucun dossier de mineur pour le pair', function () {
    $admin = admin();
    $p = pair();
    $v = Victime::factory()->pourPair($p)->mineure()->create();
    Cas::factory()->pourVictime($v)->create();

    expect(Victime::query()->visiblePar($p)->count())->toBe(0)->and(Cas::query()->visiblePar($p)->count())->toBe(0);

    $this->actingAs($admin);
    Livewire::test(Fiche::class, ['pair' => $p->ulid])->call('demander', 'valider-formation')->call('confirmer')->assertDispatched('toast', type: 'success');
    $p = $p->fresh();
    expect($p->formation_mineurs_validee_le)->not->toBeNull()->and(Victime::query()->visiblePar($p)->count())->toBe(1);

    app(EnregistrerFormationMineurs::class)->retirer($p, $admin);
    expect(Victime::query()->visiblePar($p->fresh())->count())->toBe(0);
    expect(Activity::whereIn('event', ['pair.formation_mineurs_validee', 'pair.formation_mineurs_retiree'])->count())->toBe(2);
});

it('n\'offre pas l\'attestation de formation à un pair non actif', function () {
    $admin = admin();
    expect($admin->can('gererFormation', pair(['statut' => StatutUtilisateur::Suspendu])))->toBeFalse();
});

it('ne permet pas d\'assigner statut, rôle ou 2FA en masse', function () {
    $u = new User(['prenom' => 'A', 'nom' => 'B', 'statut' => 'actif', 'password' => 'x', 'two_factor_secret' => 'y', 'formation_mineurs_validee_le' => now(), 'email' => 'x@y.invalid']);
    expect($u->statut)->toBeNull()->and($u->password)->toBeNull()->and($u->formation_mineurs_validee_le)->toBeNull()->and($u->email)->toBeNull();
});

it('refuse une action inconnue ou sans cible cochée', function () {
    $this->actingAs(admin());
    Livewire::test(Index::class)->set('selection', [])->call('demander', 'suspendre')->assertSet('action', '');
    Livewire::test(Index::class)->call('demander', 'supprimer')->assertStatus(422);
    Livewire::test(Fiche::class, ['pair' => pair()->ulid])->call('demander', 'detruire')->assertStatus(422);
});

it('suspend en masse seulement les comptes cochés, ignore tout identifiant non-pair', function () {
    $admin = admin();
    $this->actingAs($admin);
    $a = pair();
    $b = pair();
    $reste = pair();

    Livewire::test(Index::class)->set('selection', [$a->ulid, $b->ulid])->call('demander', 'suspendre')->assertSet('action', 'suspendre')->call('confirmer')->assertDispatched('toast');
    expect($a->fresh()->statut)->toBe(StatutUtilisateur::Suspendu)->and($b->fresh()->statut)->toBe(StatutUtilisateur::Suspendu)->and($reste->fresh()->statut)->toBe(StatutUtilisateur::Actif);

    // Un identifiant d'administrateur glissé dans la sélection est ignoré : aucune action sur lui.
    Livewire::test(Index::class)->set('selection', [$admin->ulid, $reste->ulid])->call('demander', 'suspendre')->call('confirmer');
    expect($admin->fresh()->statut)->toBe(StatutUtilisateur::Actif)->and($reste->fresh()->statut)->toBe(StatutUtilisateur::Suspendu);
});

it('réaffecte en masse depuis la liste avec aperçu des éléments transférés', function () {
    $this->actingAs(admin());
    $s1 = pair();
    $s2 = pair();
    $cible = pair();
    foreach ([$s1, $s2] as $s) {
        $v = Victime::factory()->pourPair($s)->create();
        Cas::factory()->pourVictime($v)->create();
    }

    Livewire::test(Index::class)->set('selection', [$s1->ulid, $s2->ulid])
        ->assertSeeHtml('2 personne(s) accompagnée(s) et 2 cas')
        ->call('executer', 'reaffecter', [])->assertDispatched('toast', type: 'error')
        ->call('executer', 'reaffecter', ['cible' => $cible->ulid])->assertHasNoErrors();
    expect(Victime::where('pair_referent_id', $cible->id)->count())->toBe(2)->and(Cas::where('pair_responsable_id', $cible->id)->count())->toBe(2);
});

it('protège l\'invitation contre les valeurs falsifiées du formulaire d\'édition', function () {
    $this->actingAs(admin());
    $a = pair(['email' => 'a.unique@besypo.invalid']);
    $b = pair(['email' => 'b.unique@besypo.invalid']);

    Livewire::test(Formulaire::class, ['pair' => $a->ulid])->set('form.email', 'b.unique@besypo.invalid')->call('enregistrer')->assertHasErrors(['form.email' => 'unique']);
    expect(fn () => Livewire::test(Formulaire::class, ['pair' => $a->ulid])->set('form.editeId', $b->id))->toThrow('Cannot update locked property');
    expect($a->fresh()->email)->toBe('a.unique@besypo.invalid');
});
