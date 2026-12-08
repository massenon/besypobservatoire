<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/** Paramètres par défaut. Rétention : valeur nulle = conservation illimitée (décision client 2026-12-07). */
class ParametresSeeder extends Seeder
{
    public function run(): void
    {
        $lignes = [
            ['organisation.nom', 'organisation', 'BESYP (Bénin Synergies PLUS)', 'texte'],
            ['retention.victimes_mois', 'retention', null, 'entier'],
            ['retention.messages_mois', 'retention', null, 'entier'],
            ['retention.journal_acces_mois', 'retention', null, 'entier'],
            ['securite.tentatives_max', 'securite', '5', 'entier'],
            ['securite.double_facteur_pairs', 'securite', 'recommande', 'texte'],
            ['export.seuil_confidentialite', 'export', '5', 'entier'],
            ['export.seuil_confidentialite_mineurs', 'export', '10', 'entier'],
            ['securite.photos_autorisees', 'securite', 'false', 'booleen'],
            // Seuils d'âge PROVISOIRES : à fixer par le juriste (PROPOSITION_MINEURS §8).
            ['victimes.age_majorite', 'victimes', '18', 'entier'],
            ['victimes.age_jeune_enfant', 'victimes', '15', 'entier'],
        ];

        foreach ($lignes as [$cle, $groupe, $valeur, $type]) {
            DB::table('parametres')->updateOrInsert(
                ['cle' => $cle],
                ['groupe' => $groupe, 'valeur' => $valeur, 'type' => $type, 'chiffre' => false, 'updated_at' => now()],
            );
        }
    }
}
