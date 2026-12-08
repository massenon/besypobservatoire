<?php

declare(strict_types=1);

use App\Domain\Enums\StatutUtilisateur;
use App\Notifications\NouvelleDemandeInscription;
use App\Notifications\VerifierAdresseEmail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;

beforeEach(fn () => Notification::fake());

it('vérifie l\'e-mail par lien signé sans être connecté puis affiche l\'écran d\'attente', function () {
    $user = demandeEnAttente();
    $admin = admin();

    $this->get(VerifierAdresseEmail::lien($user))->assertRedirect(route('attente-approbation'));

    $user->refresh();
    expect($user->email_verified_at)->not->toBeNull()->and($user->statut)->toBe(StatutUtilisateur::EnAttente);
    $this->assertGuest();
    Notification::assertSentTo($admin, NouvelleDemandeInscription::class);
    $this->get(route('attente-approbation'))->assertOk()->assertSee('Votre demande est en attente');
});

it('ne prévient les administrateurs qu\'une seule fois même si le lien est rejoué', function () {
    $user = demandeEnAttente();
    $admin = admin();
    $lien = VerifierAdresseEmail::lien($user);

    $this->get($lien);
    $this->get($lien);

    Notification::assertSentToTimes($admin, NouvelleDemandeInscription::class, 1);
});

it('refuse un lien expiré, altéré ou dont le hachage ne correspond pas', function () {
    $user = demandeEnAttente();

    $expire = VerifierAdresseEmail::lien($user);
    $this->travel(61)->minutes();
    $this->get($expire)->assertRedirect(route('verification.notice'));

    $this->travelBack();
    $altere = preg_replace("#/[0-9a-f]{40}\?#", '/'.str_repeat('0', 40).'?', VerifierAdresseEmail::lien($user));
    $this->get($altere)->assertRedirect(route('verification.notice'));

    expect($user->fresh()->email_verified_at)->toBeNull();
});

it('ne donne aucun accès : un compte vérifié mais non approuvé ne peut pas se connecter', function () {
    $user = demandeEnAttente();
    $this->get(VerifierAdresseEmail::lien($user));

    $this->from('/connexion')->post('/connexion', ['email' => $user->email, 'password' => MDP_TEST])
        ->assertSessionHasErrors(['email' => 'Identifiants invalides ou compte indisponible.']);
    $this->assertGuest();
});

it('renvoie le lien avec la même réponse que l\'adresse existe ou non', function () {
    $user = demandeEnAttente();

    $connu = $this->from('/verification-email')->post('/verification-email/envoyer', ['email' => $user->email]);
    $inconnu = $this->from('/verification-email')->post('/verification-email/envoyer', ['email' => 'inconnue@besypo.invalid']);

    expect($connu->getStatusCode())->toBe($inconnu->getStatusCode());
    expect($connu->getSession()->get('status'))->toBe($inconnu->getSession()->get('status'));
    Notification::assertSentToTimes($user, VerifierAdresseEmail::class, 1);
    Notification::assertCount(1);
});

it('ne renvoie pas de lien à un compte déjà vérifié ou actif', function () {
    $actif = pair();

    $this->post('/verification-email/envoyer', ['email' => $actif->email])->assertRedirect();

    Notification::assertNothingSent();
});

it('limite le renvoi à 6 par heure et par adresse', function () {
    $user = demandeEnAttente();
    RateLimiter::clear('x');

    foreach (range(1, 6) as $i) {
        $this->post('/verification-email/envoyer', ['email' => $user->email])->assertRedirect();
    }

    $this->post('/verification-email/envoyer', ['email' => $user->email])->assertStatus(429);
});

it('traite un compte déjà actif comme déjà confirmé', function () {
    $user = demandeEnAttente();
    $user->forceFill(['statut' => StatutUtilisateur::Actif])->save();

    $this->get(VerifierAdresseEmail::lien($user))->assertRedirect(route('login'));
    Notification::assertNothingSent();
});
