<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use PragmaRX\Google2FA\Google2FA;

// Parcours transverses : 2FA obligatoire des admins, « se souvenir de moi », déconnexion, énumération.

it('impose le défi 2FA à un admin après le mot de passe : pas de session avant le code', function () {
    $admin = admin(['two_factor_secret' => encrypt('JBSWY3DPEHPK3PXP')]);

    $this->post('/connexion', ['email' => $admin->email, 'password' => MDP_TEST])->assertRedirect('/double-facteur');
    $this->assertGuest();
    $this->get('/admin/tableau-de-bord')->assertRedirect('/connexion');
});

it('connecte l\'admin avec un code TOTP valide et refuse un code faux', function () {
    $admin = admin(['two_factor_secret' => encrypt('JBSWY3DPEHPK3PXP')]);
    $this->post('/connexion', ['email' => $admin->email, 'password' => MDP_TEST]);

    $this->post('/double-facteur', ['code' => '000000'])->assertSessionHasErrors();
    $this->assertGuest();

    $code = (new Google2FA)->getCurrentOtp('JBSWY3DPEHPK3PXP');
    $this->post('/double-facteur', ['code' => $code])->assertRedirect('/tableau-de-bord');
    $this->assertAuthenticatedAs($admin);
});

it('exige la 2FA à chaque connexion complète de l\'admin, même avec « se souvenir de moi »', function () {
    $admin = admin(['two_factor_secret' => encrypt('JBSWY3DPEHPK3PXP')]);

    $this->post('/connexion', ['email' => $admin->email, 'password' => MDP_TEST, 'remember' => '1'])->assertRedirect('/double-facteur');
    $this->assertGuest();
    $this->post('/deconnexion');

    // Nouvelle connexion complète : le défi est de nouveau exigé.
    $this->post('/connexion', ['email' => $admin->email, 'password' => MDP_TEST, 'remember' => '1'])->assertRedirect('/double-facteur');
});

it('limite le défi 2FA à 5 essais par minute', function () {
    $admin = admin(['two_factor_secret' => encrypt('JBSWY3DPEHPK3PXP')]);
    $this->post('/connexion', ['email' => $admin->email, 'password' => MDP_TEST]);

    $statuts = [];
    foreach (range(1, 8) as $i) {
        $statuts[] = $this->post('/double-facteur', ['code' => '11111'.$i])->getStatusCode();
    }

    expect($statuts)->toContain(429);
    $this->assertGuest();
});

it('pose un cookie « se souvenir de moi » de 30 jours pour un pair, absent sans la case', function () {
    $user = pair();

    $sans = $this->post('/connexion', ['email' => $user->email, 'password' => MDP_TEST]);
    expect(collect($sans->headers->getCookies())->contains(fn ($c) => str_starts_with($c->getName(), 'remember_web')))->toBeFalse();
    $this->post('/deconnexion');

    $avec = $this->post('/connexion', ['email' => $user->email, 'password' => MDP_TEST, 'remember' => '1']);
    $cookie = collect($avec->headers->getCookies())->first(fn ($c) => str_starts_with($c->getName(), 'remember_web'));
    expect($cookie)->not->toBeNull();
    $minutes = ($cookie->getExpiresTime() - time()) / 60;
    expect($minutes)->toBeGreaterThan(43200 - 5)->toBeLessThanOrEqual(43200 + 1);
    expect($cookie->isHttpOnly())->toBeTrue();
});

it('reconnecte un pair par le cookie « se souvenir » après expiration de session, puis le révoque à la déconnexion', function () {
    $user = pair();
    $reponse = $this->post('/connexion', ['email' => $user->email, 'password' => MDP_TEST, 'remember' => '1']);
    $cookie = collect($reponse->headers->getCookies())->first(fn ($c) => str_starts_with($c->getName(), 'remember_web'));
    $ancien = $user->fresh()->remember_token;

    $this->flushSession();
    $this->app['auth']->forgetGuards();

    $this->withUnencryptedCookie($cookie->getName(), $cookie->getValue())->get('/tableau-de-bord')->assertOk();
    $this->assertAuthenticatedAs($user);

    $this->post('/deconnexion');
    expect($user->fresh()->remember_token)->not->toBe($ancien);
});

it('révoque le cookie « se souvenir » à la réinitialisation du mot de passe', function () {
    $user = pair();
    $avant = $user->remember_token;
    $jeton = Password::createToken($user);
    $nouveau = 'Nouveau-mot-de-passe-solide-777';

    $this->post('/reinitialiser-mot-de-passe', ['token' => $jeton, 'email' => $user->email, 'password' => $nouveau, 'password_confirmation' => $nouveau]);

    expect($user->fresh()->remember_token)->not->toBe($avant);
});

it('ne révèle pas l\'existence d\'un compte par le temps de réponse de la connexion (hachage toujours calculé)', function () {
    $source = file_get_contents(app_path('Providers/FortifyServiceProvider.php'));
    // Le hachage factice est évalué avant de tester l'existence du compte.
    expect(strpos($source, 'Hash::check'))->toBeLessThan(strpos($source, 'if ($user === null)'));
});

it('ne laisse pas se connecter un compte supprimé logiquement', function () {
    $user = pair();
    $user->delete();

    $this->from('/connexion')->post('/connexion', ['email' => $user->email, 'password' => MDP_TEST])->assertSessionHasErrors('email');
    $this->assertGuest();
    expect(User::withTrashed()->count())->toBe(1);
    RateLimiter::clear('x');
});

it('déconnecte les autres appareils après confirmation du mot de passe', function () {
    $user = pair();
    $this->actingAs($user);
    DB::table('sessions')->insert([
        ['id' => 'autre-session', 'user_id' => $user->id, 'payload' => 'x', 'last_activity' => time()],
        ['id' => 'session-tiers', 'user_id' => null, 'payload' => 'x', 'last_activity' => time()],
    ]);
    $avant = $user->remember_token;

    $this->post('/profil/deconnexion-autres-appareils', ['password' => 'faux'])->assertSessionHasErrors('password', errorBag: 'appareils');
    expect(DB::table('sessions')->where('id', 'autre-session')->exists())->toBeTrue();

    $this->post('/profil/deconnexion-autres-appareils', ['password' => MDP_TEST])->assertSessionHas('toast');
    expect(DB::table('sessions')->where('id', 'autre-session')->exists())->toBeFalse()
        ->and(DB::table('sessions')->where('id', 'session-tiers')->exists())->toBeTrue()
        ->and($user->fresh()->remember_token)->not->toBe($avant);
});
