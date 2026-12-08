<?php

declare(strict_types=1);

use App\Domain\Enums\DecisionDemande;
use App\Domain\Enums\StatutUtilisateur;
use App\Livewire\Auth\Inscription;
use App\Models\DemandeAcces;
use App\Models\User;
use App\Notifications\InscriptionNonAboutie;
use App\Notifications\VerifierAdresseEmail;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;

// Inscription du pair en 3 étapes (THREESTEP §1) : validation par étape, création en attente, aucune énumération.

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    Notification::fake();
});

it('affiche la page d\'inscription avec la barre de progression', function () {
    $this->get('/inscription')->assertOk()
        ->assertSee('Étape 1 : votre identité')
        ->assertSee('aria-label="Progression de l\'inscription"', false)
        ->assertSee('aria-current="step"', false);
});

it('redirige un utilisateur connecté hors de l\'inscription', function () {
    $this->actingAs(pair())->get('/inscription')->assertRedirect();
});

it('valide chaque étape avant de passer à la suivante', function () {
    Livewire::test(Inscription::class)
        ->call('suivant')
        ->assertSet('step', 1)
        ->assertHasErrors(['prenom' => 'required', 'nom' => 'required', 'ville' => 'required'])
        ->set('prenom', 'A1')->set('nom', 'Ok')->set('ville', 'Cotonou')
        ->call('suivant')
        ->assertHasErrors(['prenom' => 'regex']);
});

it('refuse à l\'étape 2 un mot de passe court, non confirmé ou contenant l\'identifiant', function () {
    $t = Livewire::test(Inscription::class)
        ->set('prenom', 'Awa')->set('nom', 'Testeur')->set('ville', 'Cotonou')->set('pays', 'Bénin')
        ->call('suivant')->assertSet('step', 2);

    $t->set('email', 'pas-un-email')->set('motDePasse', 'court')->set('motDePasseConfirmation', 'autre')
        ->call('suivant')->assertSet('step', 2)
        ->assertHasErrors(['email', 'motDePasse', 'motDePasseConfirmation']);

    $t->set('email', 'jean.dupont@besypo.invalid')->set('motDePasse', 'jean.dupont-Secret-42')->set('motDePasseConfirmation', 'jean.dupont-Secret-42')
        ->call('suivant')->assertHasErrors('motDePasse');

    $t->set('email', 'x@besypo.invalid')->set('telephone', '0612345678')->set('motDePasse', 'Une-phrase-secrete-longue-42')->set('motDePasseConfirmation', 'Une-phrase-secrete-longue-42')
        ->call('suivant')->assertHasErrors('telephone');
});

it('crée un compte en attente, sans accès, avec la charte et un e-mail de vérification', function () {
    inscriptionJusquEtape3()->call('envoyer')->assertRedirect(route('verification.notice'));

    $user = User::where('email', 'nouvelle.pair@besypo.invalid')->firstOrFail();
    expect($user->statut)->toBe(StatutUtilisateur::EnAttente)
        ->and($user->email_verified_at)->toBeNull()
        ->and($user->hasRole('pair'))->toBeTrue()
        ->and($user->engagement_version)->toBe(config('besypo.engagement.version'))
        ->and($user->engagement_accepte_le)->not->toBeNull()
        ->and($user->password)->not->toBe('Une-phrase-secrete-longue-42');

    $demande = DemandeAcces::where('user_id', $user->id)->firstOrFail();
    expect($demande->decision)->toBe(DecisionDemande::EnAttente)
        ->and($demande->ip_hash)->toHaveLength(64);

    Notification::assertSentTo($user, VerifierAdresseEmail::class);
    $this->assertGuest();
});

it('ne stocke jamais le mot de passe en session ni en clair en base', function () {
    $t = inscriptionJusquEtape3();
    expect(json_encode(session()->all()))->not->toContain('Une-phrase-secrete-longue-42');
    $t->call('envoyer');
    expect(json_encode(session()->all()))->not->toContain('Une-phrase-secrete-longue-42');
    expect(json_encode(User::all()->toArray()))->not->toContain('Une-phrase-secrete-longue-42');
});

it('exige les trois engagements à l\'étape 3', function () {
    $t = inscriptionJusquEtape3();
    $t->set('accepteConditions', false)->call('envoyer')->assertHasErrors('accepteConditions');
    expect(User::where('email', 'nouvelle.pair@besypo.invalid')->exists())->toBeFalse();
});

it('donne la même réponse pour une adresse déjà utilisée (pas d\'énumération) et prévient son titulaire', function () {
    $existant = pair(['email' => 'nouvelle.pair@besypo.invalid']);
    $avant = User::count();

    $reponse = inscriptionJusquEtape3()->call('envoyer');
    $reponse->assertRedirect(route('verification.notice'))->assertHasNoErrors();

    expect(User::count())->toBe($avant);
    Notification::assertSentOnDemand(InscriptionNonAboutie::class, fn ($n, $canaux, $notifiable) => $notifiable->routes['mail'] === 'nouvelle.pair@besypo.invalid');
    Notification::assertNotSentTo($existant, VerifierAdresseEmail::class);
});

it('traite un téléphone déjà utilisé comme un doublon silencieux', function () {
    pair(['telephone' => '+22901234567']);
    $avant = User::count();

    inscriptionJusquEtape3()->call('envoyer')->assertRedirect(route('verification.notice'))->assertHasNoErrors();

    expect(User::count())->toBe($avant);
});

it('ne crée rien quand le piège à robots est rempli, mais répond comme un succès', function () {
    inscriptionJusquEtape3()->set('siteWeb', 'http://spam.invalid')->call('envoyer')->assertRedirect(route('verification.notice'));

    expect(User::where('email', 'nouvelle.pair@besypo.invalid')->exists())->toBeFalse();
    Notification::assertNothingSent();
});

it('refuse un envoi trop rapide (délai minimal de 3 secondes)', function () {
    $d = donneesInscription();
    $t = Livewire::test(Inscription::class);
    foreach (['prenom', 'nom', 'genre', 'ville', 'pays'] as $c) {
        $t->set($c, $d[$c]);
    }
    $t->call('suivant');
    foreach (['email', 'telephone', 'motDePasse', 'motDePasseConfirmation'] as $c) {
        $t->set($c, $d[$c]);
    }
    $t->call('suivant');
    foreach (['accepteConfidentialite', 'accepteUsageDonnees', 'accepteConditions'] as $c) {
        $t->set($c, true);
    }
    $t->call('envoyer')->assertHasErrors('general');

    expect(User::where('email', $d['email'])->exists())->toBeFalse();
});

it('limite les envois à 5 par heure et par adresse IP', function () {
    RateLimiter::clear('inscription:127.0.0.1');
    foreach (range(1, 5) as $i) {
        inscriptionJusquEtape3(['email' => "essai{$i}@besypo.invalid", 'telephone' => ''])->call('envoyer')->assertRedirect();
    }

    inscriptionJusquEtape3(['email' => 'essai6@besypo.invalid', 'telephone' => ''])->call('envoyer')->assertHasErrors('general');
    expect(User::where('email', 'essai6@besypo.invalid')->exists())->toBeFalse();
});

it('empêche d\'atteindre l\'étape 3 par l\'URL sans avoir validé les étapes précédentes', function () {
    Livewire::withQueryParams(['etape' => 3])->test(Inscription::class)->assertSet('step', 1);
});

it('conserve l\'identité et l\'e-mail après un rechargement, mais jamais le mot de passe', function () {
    inscriptionJusquEtape3();

    Livewire::withQueryParams(['etape' => 3])->test(Inscription::class)
        ->assertSet('prenom', 'Awa')->assertSet('email', 'nouvelle.pair@besypo.invalid')
        ->assertSet('motDePasse', '')->assertSet('step', 2);
});

it('permet de revenir en arrière sans perdre les données', function () {
    inscriptionJusquEtape3()->call('precedent')->assertSet('step', 2)->assertSet('email', 'nouvelle.pair@besypo.invalid')
        ->call('precedent')->assertSet('step', 1)->assertSet('prenom', 'Awa');
});

it('n\'offre aucune inscription publique pour un administrateur', function () {
    $this->get('/admin/register')->assertNotFound();
    $this->get('/register')->assertNotFound();
});

it('empêche l\'élévation de privilège : statut, rôle et chronomètre ne sont pas modifiables par le client', function () {
    $t = inscriptionJusquEtape3();
    expect(fn () => $t->set('statut', 'actif'))->toThrow(Exception::class);
    expect(fn () => $t->set('etape3Debut', 1))->toThrow(Exception::class);
});
