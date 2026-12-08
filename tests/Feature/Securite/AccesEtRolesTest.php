<?php

declare(strict_types=1);

use App\Domain\Enums\RoleUtilisateur;
use Illuminate\Support\Facades\Route;
use Spatie\Activitylog\Models\Activity;

// TS-01, TS-04, TS-05 : accès anonyme, rôles, pas d'inscription ouverte, fichiers sensibles.

it('redirige les anonymes vers la connexion sur toute route privée', function (string $chemin) {
    $this->get($chemin)->assertRedirect('/connexion');
})->with(['/tableau-de-bord', '/admin/tableau-de-bord', '/profil/securite', '/verrouillage']);

it('ne propose aucune inscription générique ni administrateur (404)', function (string $methode, string $chemin) {
    $this->call($methode, $chemin, ['email' => 'x@besypo.invalid'])->assertNotFound();
})->with([
    ['GET', '/register'], ['POST', '/register'],     ['GET', '/admin/register'], ['POST', '/admin/register'], ['GET', '/admin/inscription'],
]);

it('renvoie 404 pour les anciens scripts de suppression et de changement de rôle', function (string $chemin) {
    $this->get($chemin)->assertNotFound();
    $this->post($chemin)->assertNotFound();
    $this->delete($chemin)->assertNotFound();
})->with(['/delete_victime.php', '/delete_pair.php', '/change_pair.php', '/admin/delete_user.php', '/pair/error_log']);

it('interdit la zone admin à un pair (403) et l\'ouvre à un admin avec 2FA', function () {
    $this->actingAs(pair())->get('/admin/tableau-de-bord')->assertForbidden();
    $this->actingAs(admin())->get('/admin/tableau-de-bord')->assertOk()->assertSee('Administration');
});

it('autorise le super administrateur partout dans la zone admin', function () {
    $super = utilisateur(RoleUtilisateur::SuperAdmin, [], true);

    $this->actingAs($super)->get('/admin/tableau-de-bord')->assertOk();
    expect($super->can('utilisateurs_roles.modifier'))->toBeTrue();
});

it('exige la 2FA pour un admin : seule la page de sécurité est accessible sans elle', function () {
    $admin = utilisateur(RoleUtilisateur::Admin, [], false);

    $this->actingAs($admin)->get('/tableau-de-bord')->assertRedirect('/profil/securite');
    $this->actingAs($admin)->get('/admin/tableau-de-bord')->assertRedirect('/profil/securite');
    $this->actingAs($admin)->get('/profil/securite')->assertOk()->assertSee('Activer la double authentification');
});

it('ne rend pas la 2FA obligatoire pour un pair (recommandée)', function () {
    $this->actingAs(pair())->get('/tableau-de-bord')->assertOk();
});

it('exige un compte vérifié pour l\'espace privé', function () {
    $user = pair(['email_verified_at' => null]);

    $this->actingAs($user)->get('/tableau-de-bord')->assertRedirect('/verification-email');
});

it('protège toute route non sûre par l\'authentification, sauf les routes d\'authentification listées', function () {
    $publiques = ['login.store', 'password.email', 'password.update', 'two-factor.login', 'livewire.update', 'livewire.upload-file', 'verification.send'];
    $manquantes = [];

    foreach (Route::getRoutes() as $route) {
        $nonSure = array_diff($route->methods(), ['GET', 'HEAD']);
        if ($nonSure === []) {
            continue;
        }
        $nom = (string) $route->getName();
        $middlewares = $route->gatherMiddleware();
        $protege = collect($middlewares)->contains(fn ($m) => is_string($m) && (str_starts_with($m, 'auth') || str_starts_with($m, 'guest')));
        if (! $protege && ! in_array($nom, $publiques, true) && ! str_contains($nom, 'livewire.')) {
            $manquantes[] = implode('|', $nonSure).' '.$route->uri().' ('.$nom.')';
        }
    }

    expect($manquantes)->toBe([]);
});

it('protège toute route de la zone privée par un contrôle de rôle ou d\'autorisation', function () {
    foreach (Route::getRoutes() as $route) {
        if (! str_starts_with($route->uri(), 'admin')) {
            continue;
        }
        $middlewares = implode(',', $route->gatherMiddleware());
        expect($middlewares)->toContain('auth')->toContain('role:');
    }
});

it('journalise les accès refusés sans donnée personnelle', function () {
    $user = pair();
    $this->actingAs($user)->get('/admin/tableau-de-bord')->assertForbidden();

    $ligne = Activity::where('event', 'acces.refuse')->first();
    expect($ligne)->not->toBeNull()
        ->and($ligne->route)->toBe('admin.tableau-de-bord')
        ->and($ligne->causer_id)->toBe($user->id)
        ->and(json_encode($ligne->properties))->not->toContain($user->email)->not->toContain($user->nom);
});

it('ne sert aucun fichier sensible', function (string $chemin) {
    $this->get($chemin)->assertNotFound();
})->with([
    '/.env', '/.env.example', '/composer.json', '/composer.lock', '/artisan', '/vendor/autoload.php', '/storage/logs/laravel.log',
    '/storage/app/private/x', '/database/migrations/x', '/error_log', '/php.ini', '/.user.ini', '/base.apk', '/dump.sql', '/.git/config', '/config/app.php',
]);

it('durcit public/.htaccess et fournit le .htaccess racine cPanel', function () {
    $public = file_get_contents(base_path('public/.htaccess'));
    $racine = file_get_contents(base_path('deploy/cpanel/htaccess-racine'));

    foreach ([$public, $racine] as $contenu) {
        expect($contenu)->toContain('env')->toContain('sql')->toContain('log')->toContain('Options -Indexes');
    }
    expect($racine)->toContain('public/')->toContain('composer')->toContain('vendor');
});
