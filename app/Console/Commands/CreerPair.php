<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Pairs\CreerPair as CreerPairAction;
use App\Domain\Enums\RoleUtilisateur;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

/** Crée un pair et lui envoie l'invitation (mêmes règles que l'écran d'administration). L'acteur est un administrateur existant. */
class CreerPair extends Command
{
    protected $signature = 'besypo:creer-pair {email : Adresse e-mail du pair} {--prenom= : Prénom} {--nom= : Nom} {--ville= : Ville} {--telephone= : Téléphone international} {--par= : E-mail de l\'administrateur qui invite}';

    protected $description = 'Crée un pair éducateur et lui envoie l\'invitation d\'activation';

    public function handle(CreerPairAction $creer): int
    {
        $acteur = User::query()->role([RoleUtilisateur::Admin->value, RoleUtilisateur::SuperAdmin->value])->where('email', mb_strtolower((string) $this->option('par')))->first();
        if ($acteur === null) {
            $this->error('Indiquez --par=<e-mail d\'un administrateur existant>.');

            return self::FAILURE;
        }

        $donnees = [
            'prenom' => (string) $this->option('prenom'), 'nom' => (string) $this->option('nom'), 'email' => mb_strtolower((string) $this->argument('email')),
            'telephone' => $this->option('telephone') ?: null, 'genre' => 'non_precise', 'ville' => (string) ($this->option('ville') ?: 'Cotonou'), 'pays' => 'Bénin', 'adresse' => null,
        ];
        $validateur = Validator::make($donnees, [
            'prenom' => ['required', 'min:2', 'max:80'], 'nom' => ['required', 'min:2', 'max:80'],
            'email' => ['required', 'email:rfc', 'max:190', 'unique:users,email'], 'telephone' => ['nullable', 'regex:/^\+[1-9]\d{7,14}$/', 'unique:users,telephone'],
        ]);
        if ($validateur->fails()) {
            foreach ($validateur->errors()->all() as $erreur) {
                $this->error($erreur);
            }

            return self::FAILURE;
        }

        /** @var array{prenom: string, nom: string, email: string, telephone: ?string, genre: string, ville: string, pays: string, adresse: ?string} $donnees */
        $pair = $creer->handle($donnees, $acteur);
        $this->info("Pair {$pair->ulid} créé ; invitation envoyée (valable 72 h).");

        return self::SUCCESS;
    }
}
