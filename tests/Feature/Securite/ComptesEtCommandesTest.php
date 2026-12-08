<?php

declare(strict_types=1);

use App\Domain\Enums\RoleUtilisateur;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Database\Seeders\ParametresSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

// TS-16 et rôles : seeders, matrice, commande de création du super administrateur.

it('seede exactement les rôles super_admin, admin et pair (pas de guest)', function () {
    $this->seed(RolesAndPermissionsSeeder::class);

    expect(Role::pluck('name')->sort()->values()->all())->toBe(['admin', 'pair', 'super_admin']);
});

it('est idempotent', function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $avant = Permission::count();
    $this->seed(RolesAndPermissionsSeeder::class);

    expect(Permission::count())->toBe($avant)->and(Role::count())->toBe(3);
});

it('respecte la matrice de ROLES_ET_PERMISSIONS', function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $pair = Role::findByName('pair');
    $admin = Role::findByName('admin');
    $super = Role::findByName('super_admin');

    expect($pair->hasPermissionTo('victimes.creer'))->toBeTrue()
        ->and($pair->hasPermissionTo('chat.creer'))->toBeTrue()
        ->and($pair->hasPermissionTo('pairs.voir'))->toBeFalse()
        ->and($pair->hasPermissionTo('victimes.exporter'))->toBeFalse()
        ->and($pair->hasPermissionTo('parametres.voir'))->toBeFalse()
        ->and($admin->hasPermissionTo('pairs.approuver'))->toBeTrue()
        ->and($admin->hasPermissionTo('utilisateurs_roles.modifier'))->toBeFalse()
        ->and($admin->hasPermissionTo('parametres.modifier_secrets'))->toBeFalse()
        ->and($admin->hasPermissionTo('victimes.exporter_donnees_sensibles'))->toBeFalse()
        ->and($super->permissions()->count())->toBe(Permission::count());
});

it('ne définit aucun rôle victime ni modérateur', function () {
    $this->seed(RolesAndPermissionsSeeder::class);

    expect(Role::whereIn('name', ['victime', 'moderateur', 'guest'])->count())->toBe(0);
});

it('refuse DemoSeeder hors APP_ENV=local', function () {
    expect(app()->environment('local'))->toBeFalse();

    expect(fn () => $this->seed(DemoSeeder::class))->toThrow(RuntimeException::class);
    expect(User::count())->toBe(0);
});

it('crée les comptes de démonstration en local avec des mots de passe aléatoires', function () {
    app()['env'] = 'local';

    $this->seed(DemoSeeder::class);

    expect(User::count())->toBe(3);
    foreach (User::all() as $user) {
        expect($user->email)->toEndWith('.invalid')->and(Hash::info($user->password)['algoName'])->toBe('bcrypt');
    }
});

it('seede une rétention illimitée (valeur nulle) par défaut', function () {
    $this->seed(ParametresSeeder::class);

    expect(DB::table('parametres')->where('cle', 'retention.victimes_mois')->value('valeur'))->toBeNull()
        ->and(config('besypo.retention.victimes_mois'))->toBeNull();
});

it('crée un super admin avec mot de passe généré, affiché une fois, jamais stocké en clair', function () {
    $this->artisan('besypo:creer-super-admin', [
        '--email' => 'chef@besypo.invalid', '--prenom' => 'Chef', '--nom' => 'Test', '--generer-mot-de-passe' => true,
    ])->expectsOutputToContain('Mot de passe généré')->assertSuccessful();

    $user = User::where('email', 'chef@besypo.invalid')->firstOrFail();
    expect($user->hasRole(RoleUtilisateur::SuperAdmin->value))->toBeTrue()
        ->and($user->estActif())->toBeTrue()
        ->and($user->aDoubleFacteur())->toBeFalse()
        ->and($user->doitActiverDoubleFacteur())->toBeTrue()
        ->and(Hash::info($user->password)['algoName'])->toBe('bcrypt');
});

it('refuse la création non interactive sans option de génération', function () {
    $this->artisan('besypo:creer-super-admin', ['--email' => 'x@besypo.invalid', '--prenom' => 'X', '--nom' => 'Y', '--no-interaction' => true])
        ->assertFailed();
    expect(User::count())->toBe(0);
});

it('refuse un e-mail déjà utilisé et un rôle pair', function () {
    $this->artisan('besypo:creer-super-admin', ['--email' => 'a@besypo.invalid', '--prenom' => 'A', '--nom' => 'B', '--generer-mot-de-passe' => true])->assertSuccessful();
    $this->artisan('besypo:creer-super-admin', ['--email' => 'a@besypo.invalid', '--prenom' => 'A', '--nom' => 'B', '--generer-mot-de-passe' => true])->assertFailed();
    $this->artisan('besypo:creer-super-admin', ['--email' => 'b@besypo.invalid', '--prenom' => 'A', '--nom' => 'B', '--generer-mot-de-passe' => true, '--role' => 'pair'])->assertFailed();
});

it('n\'écrit aucun mot de passe ni secret dans le journal d\'activité', function () {
    $this->artisan('besypo:creer-super-admin', ['--email' => 'c@besypo.invalid', '--prenom' => 'C', '--nom' => 'D', '--generer-mot-de-passe' => true])->assertSuccessful();

    $journal = json_encode(DB::table('activity_log')->get());
    expect($journal)->not->toContain('password')->not->toContain('c@besypo.invalid');
});

it('journalise les échecs de connexion avec un e-mail haché et une IP tronquée', function () {
    $this->post('/connexion', ['email' => 'Cible@besypo.invalid', 'password' => 'mauvais-mot-de-passe-1']);

    $ligne = DB::table('activity_log')->where('event', 'login.echec')->first();
    expect($ligne)->not->toBeNull()
        ->and($ligne->ip)->toBe('127.0.0.0/24')
        ->and($ligne->properties)->not->toContain('cible@besypo.invalid')->toContain('email_hash');
});
