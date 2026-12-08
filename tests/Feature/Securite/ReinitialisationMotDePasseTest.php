<?php

declare(strict_types=1);

use App\Notifications\ReinitialisationMotDePasse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;

// TS-03 : réinitialisation par jeton unique, expirant, sans énumération.

it('donne la même réponse pour une adresse connue et inconnue', function () {
    Notification::fake();
    $user = pair();

    $connu = $this->from('/mot-de-passe-oublie')->post('/mot-de-passe-oublie', ['email' => $user->email]);
    $inconnu = $this->from('/mot-de-passe-oublie')->post('/mot-de-passe-oublie', ['email' => 'personne@besypo.invalid']);

    expect($connu->getStatusCode())->toBe($inconnu->getStatusCode());
    expect($connu->getSession()->get('status'))->toBe($inconnu->getSession()->get('status'));
    expect($connu->getContent())->not->toContain('token');
    Notification::assertSentToTimes($user, ReinitialisationMotDePasse::class, 1);
    Notification::assertCount(1);
});

it('refuse le jeton rejoué, expiré ou appartenant à un autre compte', function () {
    $user = pair();
    $autre = pair();
    $jeton = Password::createToken($user);
    $nouveau = 'Nouveau-mot-de-passe-solide-777';

    // Jeton d'un autre compte
    $this->post('/reinitialiser-mot-de-passe', ['token' => $jeton, 'email' => $autre->email, 'password' => $nouveau, 'password_confirmation' => $nouveau])
        ->assertSessionHasErrors('email');

    // Usage valide
    $this->post('/reinitialiser-mot-de-passe', ['token' => $jeton, 'email' => $user->email, 'password' => $nouveau, 'password_confirmation' => $nouveau])
        ->assertRedirect('/connexion');
    expect(Hash::check($nouveau, $user->fresh()->password))->toBeTrue();

    // Rejeu du même jeton
    $this->post('/reinitialiser-mot-de-passe', ['token' => $jeton, 'email' => $user->email, 'password' => $nouveau.'x', 'password_confirmation' => $nouveau.'x'])
        ->assertSessionHasErrors('email');
    expect(Hash::check($nouveau, $user->fresh()->password))->toBeTrue();
});

it('refuse un jeton de plus de 60 minutes', function () {
    $user = pair();
    $jeton = Password::createToken($user);

    $this->travel(61)->minutes();

    $this->post('/reinitialiser-mot-de-passe', ['token' => $jeton, 'email' => $user->email, 'password' => 'Nouveau-mot-de-passe-solide-777', 'password_confirmation' => 'Nouveau-mot-de-passe-solide-777'])
        ->assertSessionHasErrors('email');
});

it('stocke le jeton haché et n\'en garde qu\'un par compte', function () {
    $user = pair();
    $premier = Password::createToken($user);
    $second = Password::createToken($user);

    $lignes = DB::table('password_reset_tokens')->where('email', $user->email)->get();
    expect($lignes)->toHaveCount(1)->and($lignes[0]->token)->not->toBe($second)->not->toBe($premier);
    expect(Hash::check($second, $lignes[0]->token))->toBeTrue();
});

it('invalide toutes les sessions du compte après réinitialisation', function () {
    $user = pair();
    DB::table('sessions')->insert(['id' => 'abc', 'user_id' => $user->id, 'payload' => 'x', 'last_activity' => time()]);
    $jeton = Password::createToken($user);

    $this->post('/reinitialiser-mot-de-passe', ['token' => $jeton, 'email' => $user->email, 'password' => 'Nouveau-mot-de-passe-solide-777', 'password_confirmation' => 'Nouveau-mot-de-passe-solide-777']);

    expect(DB::table('sessions')->where('user_id', $user->id)->count())->toBe(0);
});

it('applique la politique de mot de passe (12 caractères minimum)', function () {
    $user = pair();
    $jeton = Password::createToken($user);

    $this->post('/reinitialiser-mot-de-passe', ['token' => $jeton, 'email' => $user->email, 'password' => 'court-123', 'password_confirmation' => 'court-123'])
        ->assertSessionHasErrors('password');
});

it('limite les demandes de réinitialisation par adresse (3/h) puis renvoie 429', function () {
    Notification::fake();
    $statuts = [];
    foreach (range(1, 5) as $i) {
        $statuts[] = $this->post('/mot-de-passe-oublie', ['email' => 'cible@besypo.invalid'])->getStatusCode();
    }
    expect($statuts)->toContain(429);
    RateLimiter::clear('x');
});
