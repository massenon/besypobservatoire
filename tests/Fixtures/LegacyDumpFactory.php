<?php

declare(strict_types=1);

namespace Tests\Fixtures;

use Illuminate\Support\Carbon;

/**
 * Fabrique un dump `mysqldump` ENTIÈREMENT FICTIF reproduisant le schéma legacy déduit du code (audit d'architecture §2.1)
 * et ses défauts de qualité attendus : doublons, comptes suspects, dates invalides, entités HTML, orphelins, mineur, etc.
 * Aucune donnée réelle : noms manifestement imaginaires, domaine `example.invalid`, hachages et jetons marqués SYNTHETIQUE.
 * Le dump est généré à l'exécution dans un dossier temporaire : aucun fichier .sql n'est versionné.
 */
final class LegacyDumpFactory
{
    /** Valeurs attendues du jeu fictif (utilisées par les tests). */
    public const ATTENDU = [
        'admin' => ['lus' => 6, 'crees' => 5, 'ignores' => 1],
        'profile' => ['lus' => 6, 'crees' => 6],
        'cas' => ['lus' => 5, 'crees' => 4, 'ignores' => 1],
        'suivicas' => ['lus' => 6, 'crees' => 4, 'ignores' => 2],
        'logs' => ['lus' => 3, 'crees' => 2, 'ignores' => 1],
        'chat_message' => ['lus' => 5, 'crees' => 4, 'ignores' => 1],
    ];

    public static function ecrire(string $dossier, bool $compresse = false): string
    {
        $chemin = rtrim($dossier, '/\\').DIRECTORY_SEPARATOR.'legacy-fictif'.($compresse ? '.sql.gz' : '.sql');
        $contenu = self::contenu();
        file_put_contents($chemin, $compresse ? (string) gzencode($contenu) : $contenu);

        return $chemin;
    }

    public static function contenu(): string
    {
        $mineure = Carbon::now()->subYears(16)->format('Y-m-d');
        $longue = str_repeat('Q', 300);

        $tables = [
            'admin' => [['id_admin', 'email', 'username', 'token', 'password', 'phonenumber', 'status', 'firstname', 'lastname', 'city', 'country', 'address', 'gender', 'state', 'birth_date', 'type_admin', 'photo'], [
                [1, 'awa.fictive@example.invalid', 'awa', 'TOKEN-SYNTHETIQUE-1', 'HASH-SYNTHETIQUE-1', '97000001', 1, 'awa', 'FICTIVE', 'Cotonou', 'Bénin', '1 rue Imaginaire', 'Feminin', 'Littoral', '1990-01-01', 'pair', 'awa.jpg'],
                [2, 'KOFFI.FICTIF@example.invalid', 'koffi', 'TOKEN-SYNTHETIQUE-2', 'HASH-SYNTHETIQUE-2', '+229 97 00 00 02', 0, 'Koffi', 'Fictif', 'Porto-Novo', 'Bénin', null, 'Masculin', null, null, 'pair', 'user.jpg'],
                [3, 'awa.fictive@example.invalid', 'awa2', 'TOKEN-SYNTHETIQUE-3', 'HASH-SYNTHETIQUE-3', null, 1, 'Doublon', 'Fictif', null, null, null, 'Feminin', null, null, 'pair', null],
                [4, 'invite.fictif@example.invalid', 'invite', 'TOKEN-SYNTHETIQUE-4', 'HASH-SYNTHETIQUE-4', null, 1, 'Invité', 'Fictif', null, null, null, 'Masculin', null, null, 'guest', null],
                [5, '', 'inscrit-public', 'TOKEN-SYNTHETIQUE-5', 'HASH-SYNTHETIQUE-5', null, 1, 'Public', 'Fictif', null, null, null, '', null, null, '', null],
                [6, 'six.fictif@example.invalid', 'six', 'TOKEN-SYNTHETIQUE-6', 'HASH-SYNTHETIQUE-6', '97000001', 1, '', '', null, null, null, 'Autre', null, null, 'pair', null],
            ]],
            'users' => [['id_user', 'email', 'username', 'token', 'password', 'sms_code'], [
                [1, 'victime1@example.invalid', 'v1', 'TOKEN-V-1', 'HASH-V-1', 11111],
                [2, 'victime2.compte@example.invalid', 'v2', 'TOKEN-V-2', 'HASH-V-2', 22222],
                [3, '', 'v3', null, null, null],
            ]],
            'profile' => [['id_profil', 'firstname', 'lastname', 'email', 'phone_number', 'gender', 'marital_status', 'occupation', 'dob', 'country', 'address', 'city', 'state', 'photo', 'id_user', 'id_pair', 'created_at', 'updated_at'], [
                [1, 'Aïcha', 'Imaginaire', 'aicha@example.invalid', '96000001', 'Feminin', 'Célibataire', 'Couturière', '1990-05-12', 'Bénin', '2 avenue Fictive', 'Cotonou', 'Littoral', 'user.jpg', 1, 1, '2023-03-01 10:00:00', '2023-03-01 10:00:00'],
                [2, 'Bako', 'Inventé', '', '+229 96 00 00 02', 'Masculin', 'marié(e)', 'Chauffeur', '1985-01-01', 'Bénin', null, 'Porto-Novo', null, null, 2, 2, '2024-02-02 08:00:00', '2024-02-02 08:00:00'],
                [3, 'Chantal', 'Rêvée', null, null, '', 'bizarre', null, '0000-00-00', null, null, null, null, null, 3, 99, '2024-03-03 08:00:00', null],
                [4, 'Dodo', 'Mineur-Fictif', 'dodo@example.invalid', null, 'Masculin', null, 'Élève', $mineure, 'Bénin', null, 'Parakou', null, null, null, 1, '2024-05-05 08:00:00', '2024-05-05 08:00:00'],
                [5, 'Edem', 'Absent', 'pas-un-email', 'abc', 'Masculin', 'Divorcé', null, '2999-01-01', null, null, null, null, null, null, 2, '2024-06-06 08:00:00', '2024-06-06 08:00:00'],
                [6, '', '', null, null, null, null, null, null, null, null, null, null, null, null, 1, 'invalide', 'invalide'],
            ]],
            'violence_type' => [['id_violence_type', 'lib_violence_type', 'description', 'status', 'slug'], [
                [1, 'Violence morale', 'Description fictive', 1, 'violence-morale'],
                [2, 'Violence physique', null, 1, 'violence-physique'],
                [3, 'violence MORALE', null, 1, 'violence-morale-2'],
                [4, 'Violence économique', '<p>Texte &amp; fictif</p>', 0, null],
            ]],
            'category' => [['id_category', 'lib_category', 'description', 'status', 'slug'], [
                [1, 'Rejet au travail', null, 1, 'rejet-au-travail'],
                [2, 'Rejet familial', null, 1, 'rejet-familial'],
                [3, 'Harcèlement', null, 1, null],
            ]],
            'cas' => [['id_cas', 'id_profile', 'id_violence_type', 'id_category', 'date_cas', 'time_cas', 'message_cas', 'number_cas', 'type_service', 'created_at'], [
                [1, 1, 1, 1, '2023-03-02', '14:30:00', 'Il m&#039;a dit &lt;b&gt;&amp; menacé&lt;/b&gt;', 'CAS#4521', 'Ecoute et Conseils', '2023-03-02 09:00:00'],
                [2, 2, 2, 3, 'pas-une-date', 'x', '<script>x</script>Texte fictif', 'CAS#4521', 'Information Utiles', '2024-02-03 09:00:00'],
                [3, 999, 1, 1, '2024-01-01', null, 'Cas sans victime', 'CAS#1', 'Consultations', '2024-01-01 09:00:00'],
                [4, 3, 77, 1, '2024-01-01', null, '', 'CAS#2', 'Autre chose', '2024-03-03 09:00:00'],
                [5, 4, 4, 2, '2024-05-06', null, 'Cas du mineur fictif', 'CAS#3', 'Consultations, Ecoute et Conseils', '2024-05-06 09:00:00'],
            ]],
            'suivicas' => [['id_suivicas', 'id_cas', 'qualification', 'action', 'suivi', 'created_at'], [
                [1, 1, 'Écoute', 'Appel &amp; écoute', 'Suivi fictif', '2023-03-05 10:00:00'],
                [2, 1, null, 'Action seule', null, '2023-03-06 10:00:00'],
                [3, 2, 'Orientation', null, 'Suivi sans date', null],
                [4, 555, 'Orphelin', 'x', 'y', '2024-01-01 10:00:00'],
                [5, 1, 'Vide', '', '', '2024-01-01 10:00:00'],
                [6, 5, $longue, 'Action fictive', null, '2024-05-07 10:00:00'],
            ]],
            'logs' => [['id', 'id_admin', 'activity', 'created_at'], [
                [1, 1, 'Ajout du pair <b>Awa Fictive</b>', '2023-03-01 09:00:00'],
                [2, 999, 'Action d\'un admin inconnu', '2023-03-02 09:00:00'],
                [3, 1, '   ', null],
            ]],
            'chat_message' => [['chat_message_id', 'from_user_id', 'to_user_id', 'chat_message', 'status', 'chat_time'], [
                [1, 1, 1, 'Bonjour, ceci est un message fictif.', 1, '2023-03-03 10:00:00'],
                [2, 2, 2, 'Second message fictif', 0, '2024-02-04 10:00:00'],
                [3, 1, 1, 'Relance fictive &amp; suite', 0, '2023-03-04 10:00:00'],
                [4, 888, 777, 'Participants inconnus', 0, '2024-01-01 10:00:00'],
                [5, 3, 1, 'Réponse fictive de la victime', 1, '2023-03-03 11:00:00'],
            ]],
            'system_setting' => [['id_system', 'company_name', 'website_name', 'website_url', 'contact', 'email', 'phone_number', 'address', 'city', 'state', 'country', 'postal_code'], [
                [1, 'Association Fictive', 'Site fictif', 'https://exemple.invalid', null, 'contact@exemple.invalid', '99000000', '3 rue Imaginaire', 'Cotonou', null, 'Bénin', null],
            ]],
        ];

        $sql = "-- Dump FICTIF généré pour les tests : aucune donnée réelle.\n/*!40101 SET NAMES utf8mb4 */;\n";
        foreach ($tables as $nom => [$colonnes, $lignes]) {
            $sql .= "DROP TABLE IF EXISTS `{$nom}`;\nCREATE TABLE `{$nom}` (\n";
            $defs = array_map(fn (string $c): string => "  `{$c}` varchar(255) DEFAULT NULL", $colonnes);
            $defs[] = "  PRIMARY KEY (`{$colonnes[0]}`),\n  KEY `idx` (`{$colonnes[1]}`)";
            $sql .= implode(",\n", $defs)."\n) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;\n";
            $sql .= "LOCK TABLES `{$nom}` WRITE;\n";
            $sql .= "INSERT INTO `{$nom}` VALUES ".implode(',', array_map(fn (array $l): string => '('.implode(',', array_map(self::litteral(...), $l)).')', $lignes)).";\n";
            $sql .= "UNLOCK TABLES;\n";
        }

        return $sql;
    }

    private static function litteral(mixed $valeur): string
    {
        if ($valeur === null) {
            return 'NULL';
        }
        if (is_int($valeur)) {
            return (string) $valeur;
        }

        return "'".strtr((string) $valeur, ['\\' => '\\\\', "'" => "\\'", "\n" => '\\n', "\r" => '\\r', "\0" => '\\0'])."'";
    }
}
