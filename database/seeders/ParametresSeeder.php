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
            ['securite.inactivite_admin_minutes', 'securite', '10', 'entier'],
            ['securite.inactivite_pair_minutes', 'securite', '15', 'entier'],
            ['organisation.site', 'organisation', 'BESYPO Observatoire', 'texte'],
            ['organisation.url', 'organisation', null, 'texte'],
            ['organisation.email', 'organisation', null, 'texte'],
            ['organisation.telephone', 'organisation', null, 'texte'],
            ['organisation.adresse', 'organisation', null, 'texte'],
            ['organisation.ville', 'organisation', 'Cotonou', 'texte'],
            ['organisation.pays', 'organisation', 'Bénin', 'texte'],
            ['securite.photos_autorisees', 'securite', 'false', 'booleen'],
            // Seuils d'âge PROVISOIRES : à fixer par le juriste (PROPOSITION_MINEURS §8).
            ['victimes.age_majorite', 'victimes', '18', 'entier'],
            ['victimes.age_jeune_enfant', 'victimes', '15', 'entier'],
        ];

        foreach ($lignes as [$cle, $groupe, $valeur, $type]) {
            // Ne jamais écraser une valeur déjà réglée par un administrateur (le seeder est rejoué à chaque déploiement).
            DB::table('parametres')->insertOrIgnore(
                ['cle' => $cle, 'groupe' => $groupe, 'valeur' => $valeur, 'type' => $type, 'chiffre' => false, 'updated_at' => now()],
            );
        }
    }
}
