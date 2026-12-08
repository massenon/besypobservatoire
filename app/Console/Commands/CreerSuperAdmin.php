<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Enums\RoleUtilisateur;
use App\Domain\Enums\StatutUtilisateur;
use App\Models\User;
use App\Services\Journal\Journal;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

use function Laravel\Prompts\password;
use function Laravel\Prompts\text;

/**
 * Création d'un super administrateur (seul moyen d'en créer un : jamais par formulaire).
 * Mot de passe saisi de façon interactive (masqué) ou généré et affiché UNE fois ; jamais écrit dans un fichier.
 */
class CreerSuperAdmin extends Command
{
    protected $signature = 'besypo:creer-super-admin
        {--email= : Adresse e-mail}
        {--prenom= : Prénom}
        {--nom= : Nom}
        {--generer-mot-de-passe : Génère un mot de passe et l\'affiche une seule fois}
        {--role=super_admin : super_admin ou admin}';

    protected $description = 'Crée un super administrateur (ou un admin) ; la 2FA sera exigée à la première connexion.';

    protected $aliases = ['besypo:admin-creer'];

    public function handle(): int
    {
        $role = RoleUtilisateur::tryFrom((string) $this->option('role'));
        if ($role === null || $role === RoleUtilisateur::Pair) {
            $this->error('Rôle invalide : super_admin ou admin.');

            return self::FAILURE;
        }

        $email = mb_strtolower(trim((string) ($this->option('email') ?: text('Adresse e-mail', required: true))));
        $prenom = trim((string) ($this->option('prenom') ?: text('Prénom', required: true)));
        $nom = trim((string) ($this->option('nom') ?: text('Nom', required: true)));

        $validation = Validator::make(compact('email', 'prenom', 'nom'), [
            'email' => ['required', 'email:rfc', 'max:190', 'unique:users,email'],
            'prenom' => ['required', 'max:100'],
            'nom' => ['required', 'max:100'],
        ]);
        if ($validation->fails()) {
            $this->error($validation->errors()->first());

            return self::FAILURE;
        }

        $genere = (bool) $this->option('generer-mot-de-passe');
        if ($genere) {
            $motDePasse = Str::password(24, symbols: true);
        } else {
            if (! $this->input->isInteractive()) {
                $this->error('Mode non interactif : utilisez --generer-mot-de-passe.');

                return self::FAILURE;
            }
            $motDePasse = password('Mot de passe (12 caractères minimum)', required: true);
            $erreur = Validator::make(['p' => $motDePasse], ['p' => [Password::default()]])->errors()->first('p');
            if ($erreur !== '') {
                $this->error($erreur);

                return self::FAILURE;
            }
        }

        $this->callSilent('db:seed', ['--class' => RolesAndPermissionsSeeder::class, '--force' => true]);

        $user = new User(['prenom' => $prenom, 'nom' => $nom]);
        $user->email = $email;
        $user->password = $motDePasse;
        $user->statut = StatutUtilisateur::Actif;
        $user->email_verified_at = now();
        $user->save();
        $user->assignRole($role->value);

        Journal::securite('compte.cree_par_commande', $user, ['role' => $role->value]);

        $this->info("Compte {$role->value} créé : {$email}");
        if ($genere) {
            $this->warn('Mot de passe généré (affiché une seule fois, non conservé) :');
            $this->line($motDePasse);
        }
        $this->line('À la première connexion, la double authentification (TOTP) devra être activée.');

        return self::SUCCESS;
    }
}
