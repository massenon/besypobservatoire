<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\ImportRun;
use App\Services\ImportLegacy\ImportateurLegacy;
use App\Services\ImportLegacy\RetourArriere;
use App\Services\ImportLegacy\Source\SourceConnexion;
use App\Services\ImportLegacy\Source\SourceDumpSql;
use App\Services\ImportLegacy\Source\SourceLegacy;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Throwable;

/**
 * Import des données historiques (BASE_DE_DONNEES §10). Le dump est fourni à l'exécution, JAMAIS versionné.
 * Hors production, l'anonymisation est obligatoire : aucune donnée réelle ne doit entrer dans un environnement de développement ou de test.
 */
class ImporterLegacy extends Command
{
    protected $signature = 'besypo:import-legacy
        {--dump= : Chemin du dump .sql ou .sql.gz (hors du dépôt)}
        {--connexion= : Nom d\'une connexion Laravel vers un schéma legacy déjà chargé (alternative à --dump)}
        {--photos= : Dossier des photos legacy à copier (ignoré avec --anonymize)}
        {--dry-run : Simule : tout est calculé puis annulé, rien n\'est conservé}
        {--anonymize : Remplace les données personnelles (OBLIGATOIRE hors production)}
        {--update : Met à jour les lignes dont le contenu legacy a changé}
        {--lot=500 : Taille des lots}
        {--rapport= : Écrit le rapport JSON (sans donnée personnelle) dans ce fichier}
        {--rollback= : Annule l\'exécution indiquée (ULID) en supprimant les lignes qu\'elle a créées}
        {--sauvegarde-confirmee : Production : confirme qu\'une sauvegarde récente de la base existe}';

    protected $description = 'Importe les données du site historique (idempotent, simulation possible, anonymisation obligatoire hors production).';

    public function handle(ImportateurLegacy $importateur, RetourArriere $retour): int
    {
        if ($this->option('rollback') !== null) {
            return $this->annuler($retour, (string) $this->option('rollback'));
        }

        $refus = $this->verifierGardeFous();
        if ($refus !== null) {
            $this->error($refus);

            return self::FAILURE;
        }

        try {
            $source = $this->source();
            $run = $importateur->executer($source, [
                'simulation' => (bool) $this->option('dry-run'),
                'anonymise' => (bool) $this->option('anonymize'),
                'mise_a_jour' => (bool) $this->option('update'),
                'lot' => max(1, (int) $this->option('lot')),
                'photos' => $this->option('photos') ?: null,
                'lance_par' => get_current_user() ?: null,
            ]);
        } catch (Throwable $e) {
            $this->error('Import interrompu : '.class_basename($e).' - '.$e->getMessage());

            return self::FAILURE;
        }

        $this->afficher($run);

        return ($run->rapport['parite']['comptes_egaux'] ?? false) ? self::SUCCESS : self::FAILURE;
    }

    /** @return string|null message de refus, ou null si l'exécution est autorisée */
    private function verifierGardeFous(): ?string
    {
        if (($this->option('dump') === null) === ($this->option('connexion') === null)) {
            return 'Indiquez exactement une source : --dump=<fichier> ou --connexion=<nom>.';
        }
        $production = app()->environment('production');
        if (! $production && ! $this->option('anonymize')) {
            return 'Refusé : hors production, l\'anonymisation est obligatoire (--anonymize). Aucune donnée réelle ne doit entrer dans cet environnement.';
        }
        if ($production && ! $this->option('dry-run') && ! $this->option('sauvegarde-confirmee')) {
            return 'Refusé : en production, confirmez qu\'une sauvegarde récente de la base existe (--sauvegarde-confirmee), ou lancez d\'abord --dry-run.';
        }
        $dump = $this->option('dump');
        if ($dump !== null) {
            $reel = realpath((string) $dump);
            if ($reel === false) {
                return 'Le dump indiqué est introuvable.';
            }
            if (! preg_match('/\.sql(\.gz)?$/i', $reel)) {
                return 'Le dump doit être un fichier .sql ou .sql.gz.';
            }
            $depot = realpath(base_path()) ?: base_path();
            $stockage = realpath(storage_path()) ?: storage_path();
            if (str_starts_with($reel, $depot) && ! str_starts_with($reel, $stockage)) {
                return 'Refusé : le dump ne doit pas se trouver dans le dépôt (risque de commit). Placez-le hors du projet.';
            }
        }

        return null;
    }

    private function source(): SourceLegacy
    {
        return $this->option('dump') !== null
            ? new SourceDumpSql((string) realpath((string) $this->option('dump')))
            : new SourceConnexion((string) $this->option('connexion'));
    }

    private function afficher(ImportRun $run): void
    {
        $rapport = $run->rapport ?? [];
        $this->info(($rapport['simulation'] ?? false ? 'SIMULATION (rien n\'est conservé) ' : 'Import terminé ').'- exécution '.$run->ulid.($rapport['anonymise'] ?? false ? ' - données anonymisées' : ''));

        $lignes = [];
        foreach ($rapport['tables'] ?? [] as $table => $s) {
            $lignes[] = [$table, $s['lus'], $s['crees'], $s['mis_a_jour'], $s['inchanges'], $s['fusionnes'], $s['ignores'] + $s['non_repris'] + $s['modifies_ignores'], $s['erreurs'], $s['parite_ok'] ? 'oui' : 'NON'];
        }
        $this->table(['Table', 'Lus', 'Créés', 'MàJ', 'Inchangés', 'Fusionnés', 'Ignorés', 'Erreurs', 'Parité'], $lignes);
        $g = $rapport['anomalies']['par_gravite'] ?? [];
        $this->line(sprintf('Anomalies : %d erreur(s), %d avertissement(s), %d information(s).', $g['erreur'] ?? 0, $g['avertissement'] ?? 0, $g['info'] ?? 0));

        if ($this->option('rapport') !== null) {
            File::put((string) $this->option('rapport'), (string) json_encode($rapport, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
            $this->line('Rapport écrit (sans donnée personnelle) : '.$this->option('rapport'));
        }
    }

    private function annuler(RetourArriere $retour, string $ulid): int
    {
        $run = ImportRun::query()->where('ulid', $ulid)->first();
        if ($run === null) {
            $this->error('Exécution introuvable.');

            return self::FAILURE;
        }
        try {
            $supprimes = $retour->executer($run);
        } catch (Throwable $e) {
            $this->error('Retour arrière impossible, rien n\'a été modifié : '.$e->getMessage());

            return self::FAILURE;
        }
        $this->info('Exécution annulée. Lignes supprimées : '.json_encode($supprimes));

        return self::SUCCESS;
    }
}
