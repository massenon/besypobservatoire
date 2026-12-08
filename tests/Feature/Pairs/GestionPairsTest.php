<?php

declare(strict_types=1);

use App\Domain\Enums\RoleUtilisateur;
use App\Domain\Enums\StatutUtilisateur;
use App\Livewire\Admin\Pairs\Fiche;
use App\Livewire\Admin\Pairs\Formulaire;
use App\Livewire\Admin\Pairs\Index;
use App\Models\Cas;
use App\Models\User;
use App\Models\Victime;
use App\Notifications\InvitationPair;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

// SCR-PAI-01 à 03 : liste, création / invitation, modification, fiche. Toutes les données sont synthétiques.

function pairStatut(StatutUtilisateur $statut = StatutUtilisateur::Actif, array $attributs = []): User
{
    return pair(['statut' => $statut] + $attributs);
}

it('réserve les pages de gestion des pairs aux administrateurs', function () {
    $cible = pair();
    $chemins = ['/admin/pairs', '/admin/pairs/nouveau', "/admin/pairs/{$cible->ulid}", "/admin/pairs/{$cible->ulid}/modifier", '/admin/parametres'];

    foreach ($chemins as $chemin) {
        auth()->logout();
        $this->get($chemin)->assertRedirect('/connexion');
    }
    $this->actingAs(pair());
    foreach ($chemins as $chemin) {
        $this->get($chemin)->assertForbidden();
    }
    $this->actingAs(admin());
    foreach ($chemins as $chemin) {
        $this->get($chemin)->assertOk();
    }
});

it('affiche les pairs par statut avec compteurs, filtre, recherche et tri', function () {
    $this->actingAs(admin());
    pairStatut(attributs: ['prenom' => 'Awa', 'nom' => 'Zinsou', 'ville' => 'Cotonou']);
    pairStatut(attributs: ['prenom' => 'Koffi', 'nom' => 'Adjovi', 'ville' => 'Parakou']);
    pairStatut(StatutUtilisateur::Suspendu, ['prenom' => 'Sam', 'nom' => 'Absenteiste']);
    pairStatut(StatutUtilisateur::Archive, ['prenom' => 'Ali', 'nom' => 'Archive']);

    Livewire::test(Index::class)
        ->assertSee('Zinsou')->assertSee('Adjovi')->assertDontSee('Absenteiste')
        ->assertSeeInOrder(['Adjovi', 'Zinsou'])
        ->set('recherche', 'koff')->assertSee('Adjovi')->assertDontSee('Zinsou')
        ->set('recherche', '')->set('ville', 'Cotonou')->assertSee('Zinsou')->assertDontSee('Adjovi')
        ->call('reinitialiser')->call('trier', 'nom')->assertSeeInOrder(['Zinsou', 'Adjovi'])
        ->call('choisirOnglet', 'suspendu')->assertSee('Absenteiste')->assertDontSee('Zinsou')
        ->call('choisirOnglet', 'archive')->assertSee('Archive');
});

it('compte victimes et cas ouverts de chaque pair', function () {
    $this->actingAs(admin());
    $p = pairStatut(attributs: ['nom' => 'Compteur']);
    $v = Victime::factory()->pourPair($p)->create();
    Cas::factory()->pourVictime($v)->create();
    Cas::factory()->pourVictime($v)->clos()->create();

    $html = Livewire::test(Index::class)->html();
    expect($html)->toContain('data-label="Victimes">1<')->toContain('data-label="Cas ouverts">1<');
});

it('affiche les états vides et neutralise les jokers de recherche', function () {
    $this->actingAs(admin());
    pairStatut(attributs: ['nom' => 'Dupont']);
    Livewire::test(Index::class)->call('choisirOnglet', 'en_attente')->assertSee('Aucune inscription en attente')
        ->call('choisirOnglet', 'actif')->set('recherche', '%')->assertSee('Aucun résultat')->assertDontSee('Dupont');
});

it('pagine par 25 et ne charge pas la relation de rôles pair par pair', function () {
    $this->actingAs(admin());
    pair(); // crée les rôles
    User::factory()->count(30)->create()->each(fn (User $u) => $u->assignRole(RoleUtilisateur::Pair->value));

    DB::enableQueryLog();
    $test = Livewire::test(Index::class);
    $requetes = count(DB::getQueryLog());
    DB::disableQueryLog();

    $test->assertSee('Page 1 sur 2')->call('nextPage')->assertSee('Page 2 sur 2');
    expect($requetes)->toBeLessThan(25); // aucun N+1 : le nombre de requêtes ne dépend pas du nombre de lignes
});

it('invite un pair : compte en attente sans mot de passe, rôle pair, e-mail, journal', function () {
    Notification::fake();
    $admin = admin();
    $this->actingAs($admin);

    Livewire::test(Formulaire::class)
        ->set('form.prenom', 'Nadège')->set('form.nom', 'Invitée')->set('form.email', 'Nadege.Invitee@besypo.invalid')
        ->set('form.telephone', '+229 97 00 00 01')->set('form.ville', 'Cotonou')->set('form.pays', 'Bénin')->set('form.adresse', 'Quartier fictif')
        ->call('enregistrer')->assertHasNoErrors()->assertRedirect();

    $nouveau = User::where('email', 'nadege.invitee@besypo.invalid')->firstOrFail();
    expect($nouveau->statut)->toBe(StatutUtilisateur::EnAttente)->and($nouveau->password)->toBeNull()->and($nouveau->telephone)->toBe('+22997000001')
        ->and($nouveau->hasRole('pair'))->toBeTrue()->and($nouveau->hasRole('admin'))->toBeFalse()
        ->and(DB::table('users')->where('id', $nouveau->id)->value('adresse'))->not->toBe('Quartier fictif'); // chiffrée
    Notification::assertSentTo($nouveau, InvitationPair::class);
    expect(Activity::where('event', 'pair.cree')->where('causer_id', $admin->id)->count())->toBe(1);
});

it('refuse un e-mail ou un téléphone déjà utilisés (y compris par un compte archivé) avec les messages du cahier', function () {
    $this->actingAs(admin());
    $existant = pairStatut(StatutUtilisateur::Archive, ['telephone' => '+22997000002']);

    Livewire::test(Formulaire::class)
        ->set('form.prenom', 'Autre')->set('form.nom', 'Personne')->set('form.email', strtoupper($existant->email))->set('form.telephone', '+22997000002')
        ->set('form.ville', 'Cotonou')->set('form.pays', 'Bénin')
        ->call('enregistrer')
        ->assertHasErrors(['form.email' => 'unique', 'form.telephone' => 'unique'])
        ->assertSee('Cette adresse e-mail est déjà utilisée')->assertSee('Ce numéro est déjà utilisé');
    expect(User::count())->toBeGreaterThan(0)->and(User::where('prenom', 'Autre')->exists())->toBeFalse();
});

it('valide les champs du formulaire', function () {
    $this->actingAs(admin());
    Livewire::test(Formulaire::class)
        ->set('form.email', 'pas-un-email')->set('form.telephone', '0123')->set('form.genre', 'inconnu')
        ->call('enregistrer')->assertHasErrors(['form.prenom', 'form.nom', 'form.email', 'form.telephone', 'form.genre', 'form.ville']);
});

it('modifie un pair et ne journalise que les noms de champs', function () {
    $admin = admin();
    $this->actingAs($admin);
    $p = pairStatut(attributs: ['ville' => 'Cotonou', 'telephone' => '+22997000003']);

    Livewire::test(Formulaire::class, ['pair' => $p->ulid])
        ->assertSet('form.email', $p->email)
        ->set('form.ville', 'Porto-Novo')->set('form.adresse', 'Rue secrète 12')
        ->call('enregistrer')->assertHasNoErrors();

    expect($p->fresh()->ville)->toBe('Porto-Novo');
    $log = Activity::where('event', 'pair.modifie')->firstOrFail();
    expect(json_encode($log->properties))->toContain('ville')->not->toContain('Porto-Novo')->not->toContain('secrète');
});

it('l\'édition conserve l\'unicité : ne se bloque pas sur ses propres valeurs', function () {
    $this->actingAs(admin());
    $p = pairStatut(attributs: ['telephone' => '+22997000004', 'ville' => 'Cotonou']);
    Livewire::test(Formulaire::class, ['pair' => $p->ulid])->call('enregistrer')->assertHasNoErrors();
});

it('affiche la fiche à onglets : profil, victimes (codes seulement), cas filtrables, activité', function () {
    $this->actingAs(admin());
    $p = pairStatut(attributs: ['prenom' => 'Fiche', 'nom' => 'Pair']);
    $v = Victime::factory()->pourPair($p)->create(['prenom' => 'Secrète', 'nom' => 'Identité']);
    Cas::factory()->pourVictime($v)->create();
    Cas::factory()->pourVictime($v)->clos()->create();

    Livewire::test(Fiche::class, ['pair' => $p->ulid])
        ->assertSee('Fiche Pair')->assertSee($p->email)
        ->call('choisirOnglet', 'victimes')->assertSee($v->code)->assertDontSee('Secrète')->assertDontSee('Identité')
        ->call('choisirOnglet', 'cas')->assertSee(Cas::first()->numero)->set('filtreCas', 'clos')->assertSee(Cas::where('statut', 'clos')->first()->numero)->assertDontSee(Cas::where('statut', 'ouvert')->first()->numero)
        ->call('choisirOnglet', 'activite')->assertSee('Aucune activité enregistrée');
});

it('renvoie 404 pour la fiche d\'un compte qui n\'est pas un pair ou qui n\'existe pas', function () {
    $admin = admin();
    $autreAdmin = admin();
    $this->actingAs($admin);
    $this->get("/admin/pairs/{$autreAdmin->ulid}")->assertNotFound();
    $this->get("/admin/pairs/{$admin->ulid}")->assertNotFound();
    $this->get('/admin/pairs/01HZZZZZZZZZZZZZZZZZZZZZZZ')->assertNotFound();
    $this->get("/admin/pairs/{$autreAdmin->ulid}/modifier")->assertNotFound();
});
