<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Enums\RoleUtilisateur;
use App\Domain\Enums\StatutUtilisateur;
use App\Models\Cas;
use App\Models\CategorieCas;
use App\Models\Consentement;
use App\Models\TexteConsentement;
use App\Models\TypeViolence;
use App\Models\User;
use App\Models\Victime;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Comptes de démonstration : refuse de s'exécuter hors APP_ENV=local.
 * Mots de passe aléatoires, affichés une seule fois dans la console, jamais stockés en clair ni écrits dans un fichier.
 * Adresses en .invalid : aucun e-mail réel possible. Aucune donnée de victime.
 */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local')) {
            throw new RuntimeException('DemoSeeder refuse de s\'exécuter hors APP_ENV=local.');
        }

        $this->call(RolesAndPermissionsSeeder::class);

        $comptes = [
            ['admin.demo@besypo.invalid', 'Awa', 'Admin-Démo', RoleUtilisateur::Admin],
            ['pair1.demo@besypo.invalid', 'Koffi', 'Pair-Démo', RoleUtilisateur::Pair],
            ['pair2.demo@besypo.invalid', 'Mariam', 'Pair-Démo', RoleUtilisateur::Pair],
        ];

        $lignes = [];
        foreach ($comptes as [$email, $prenom, $nom, $role]) {
            if (User::where('email', $email)->exists()) {
                $lignes[] = [$email, $role->value, '(déjà créé : mot de passe non réaffichable)'];

                continue;
            }
            $motDePasse = Str::password(20, symbols: false);
            $user = new User(['prenom' => $prenom, 'nom' => $nom]);
            $user->email = $email;
            $user->password = $motDePasse;
            $user->statut = StatutUtilisateur::Actif;
            $user->email_verified_at = now();
            $user->save();
            $user->assignRole($role->value);
            $lignes[] = [$email, $role->value, $motDePasse];
        }

        $this->semerDossiersSynthetiques();

        $this->command?->warn('Comptes de démonstration (mots de passe affichés une seule fois) :');
        $this->command?->table(['E-mail', 'Rôle', 'Mot de passe'], $lignes);
    }

    /** 30 victimes et 60 cas entièrement fictifs (factories, domaines .invalid), rattachés aux pairs de démonstration. */
    private function semerDossiersSynthetiques(): void
    {
        if (Victime::query()->exists()) {
            return;
        }
        $this->call([ReferentielsSeeder::class, TexteConsentementSeeder::class, ParametresSeeder::class]);

        $pairs = User::role(RoleUtilisateur::Pair->value)->where('email', 'like', '%@besypo.invalid')->get();
        $categories = CategorieCas::all();
        $types = TypeViolence::all();
        $texte = TexteConsentement::query()->where('type', 'standard')->firstOrFail();

        foreach (range(1, 30) as $i) {
            $victime = Victime::factory()->pourPair($pairs->random())->create();
            Consentement::factory()->create(['victime_id' => $victime->id, 'texte_id' => $texte->id]);
            Cas::factory()->count(2)->pourVictime($victime)->create([
                'categorie_id' => $categories->random()->id,
                'type_violence_id' => $types->random()->id,
            ]);
        }
    }
}
