<?php

declare(strict_types=1);

use App\Domain\Enums\StatutUtilisateur;
use App\Models\User;
use Illuminate\Support\Facades\RateLimiter;

// TS-04 / TS-06 : connexion, réponses neutres, statuts, verrouillage, rotation de session.

beforeEach(fn () => RateLimiter::clear('x'));

it('connecte un pair actif et envoie vers le tableau de bord', function () {
    $user = pair();

    $this->post('/connexion', ['email' => $user->email, 'password' => MDP_TEST])
        ->assertRedirect('/tableau-de-bord');
    $this->assertAuthenticatedAs($user);
});

it('donne le même message pour un compte inconnu et un mauvais mot de passe', function () {
    $user = pair();

    $inconnu = $this->from('/connexion')->post('/connexion', ['email' => 'inconnu@besypo.invalid', 'password' => 'nimportequoi-123456']);
    $mauvais = $this->from('/connexion')->post('/connexion', ['email' => $user->email, 'password' => 'nimportequoi-123456']);

    $inconnu->assertSessionHasErrors('email');
    $mauvais->assertSessionHasErrors('email');
    expect(session()->get('errors')->first('email'))->toBe('Identifiants invalides ou compte indisponible.');
    expect($inconnu->getSession()->get('errors')->first('email'))->toBe($mauvais->getSession()->get('errors')->first('email'));
    $this->assertGuest();
});

it('refuse les comptes en attente, suspendus et archivés avec le même message', function (StatutUtilisateur $statut) {
    $user = pair(['statut' => $statut]);

    $this->from('/connexion')->post('/connexion', ['email' => $user->email, 'password' => MDP_TEST])
        ->assertSessionHasErrors(['email' => 'Identifiants invalides ou compte indisponible.']);
    $this->assertGuest();
})->with([StatutUtilisateur::EnAttente, StatutUtilisateur::Suspendu, StatutUtilisateur::Archive]);

it('verrouille le compte après 5 échecs consécutifs, même avec le bon mot de passe', function () {
    $user = pair();

    // Une adresse IP différente par tentative : on teste ici le verrou de compte, pas le limiteur de débit.
    foreach (range(1, 5) as $i) {
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.'.$i])
            ->from('/connexion')->post('/connexion', ['email' => $user->email, 'password' => 'faux-mot-de-passe-'.$i]);
    }

    $user->refresh();
    expect($user->connexions_echouees)->toBe(5)->and($user->verrouille_jusqua)->not->toBeNull();

    $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.50'])
        ->from('/connexion')->post('/connexion', ['email' => $user->email, 'password' => MDP_TEST])
        ->assertSessionHasErrors('email');
    $this->assertGuest();

    // Le verrou expire : connexion à nouveau possible.
    $this->travel(16)->minutes();
    $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.51'])
        ->post('/connexion', ['email' => $user->email, 'password' => MDP_TEST])->assertRedirect('/tableau-de-bord');
});

it('limite à 5 tentatives par minute et par couple e-mail/IP (429)', function () {
    $statuts = [];
    foreach (range(1, 8) as $i) {
        $statuts[] = $this->post('/connexion', ['email' => 'cible@besypo.invalid', 'password' => 'faux-'.$i.'-mot-de-passe'])->getStatusCode();
    }

    expect($statuts)->toContain(429);
});

it('régénère l\'identifiant de session à la connexion (fixation de session)', function () {
    $user = pair();
    $this->get('/connexion');
    $avant = session()->getId();

    $this->post('/connexion', ['email' => $user->email, 'password' => MDP_TEST]);

    expect(session()->getId())->not->toBe($avant);
});

it('ignore tout paramètre de redirection externe après connexion (TS-13)', function () {
    $user = pair();

    $this->post('/connexion?redirect=https://externe.invalid', ['email' => $user->email, 'password' => MDP_TEST, 'redirect' => 'https://externe.invalid'])
        ->assertRedirect('/tableau-de-bord');
});

it('déconnecte par POST uniquement et renvoie à la connexion', function () {
    $this->actingAs(pair());

    $this->get('/deconnexion')->assertStatus(405);
    $this->post('/deconnexion')->assertRedirect('/connexion');
    $this->assertGuest();
});

it('déconnecte à la requête suivante un compte suspendu en cours de session', function () {
    $user = pair();
    $this->actingAs($user)->get('/tableau-de-bord')->assertOk();

    $user->forceFill(['statut' => StatutUtilisateur::Suspendu])->save();

    $this->get('/tableau-de-bord')->assertRedirect('/connexion');
    $this->assertGuest();
});

it('applique une durée de cookie « se souvenir » courte aux admins et longue aux pairs', function () {
    expect(config('besypo.session.admin.remember_minutes'))->toBe(1440)
        ->and(config('besypo.session.pair.remember_minutes'))->toBe(43200);

    $admin = admin();
    $this->post('/connexion', ['email' => $admin->email, 'password' => MDP_TEST, 'remember' => '1']);
    $duree = (new ReflectionProperty(auth()->guard('web'), 'rememberDuration'))->getValue(auth()->guard('web'));
    expect($duree)->toBe(1440);
});

it('ne permet pas l\'élévation de rôle ou de statut par mass assignment', function () {
    $user = new User(['prenom' => 'A', 'nom' => 'B', 'statut' => 'actif', 'password' => 'x', 'two_factor_confirmed_at' => now(), 'role' => 'admin']);

    expect($user->statut)->toBeNull();
    expect($user->two_factor_confirmed_at)->toBeNull();
});
