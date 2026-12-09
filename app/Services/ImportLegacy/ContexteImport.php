<?php

declare(strict_types=1);

namespace App\Services\ImportLegacy;

use App\Domain\Enums\GraviteAnomalie;
use App\Domain\Enums\StatutUtilisateur;
use App\Domain\Enums\TypeTexteConsentement;
use App\Models\ImportAnomalie;
use App\Models\ImportMapping;
use App\Models\ImportRun;
use App\Models\TexteConsentement;
use App\Models\User;
use App\Services\ImportLegacy\Source\SourceLegacy;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** État partagé d'une exécution : options, source, anomalies, correspondances et compteurs. Ne contient aucune donnée personnelle. */
final class ContexteImport
{
    public const ISSUES = ['crees', 'mis_a_jour', 'inchanges', 'modifies_ignores', 'ignores', 'fusionnes', 'non_repris', 'erreurs'];

    /** @var array<string, array<string, int>> */
    public array $stats = [];

    /** @var array<string, array<string, int>> code => gravité => nombre */
    public array $anomalies = [];

    /** @var array<string, int> */
    public array $champsNonRepris = [];

    /** @var array<string, int> somme des identifiants legacy lus, par table (somme de contrôle) */
    public array $sommesIds = [];

    /** @var list<array{id_legacy: int, numero_legacy: ?string, numero: string}> */
    public array $correspondanceNumeros = [];

    /** @var array<string, ImportMapping|null> */
    private array $cacheMappings = [];

    /** @var array<string, int> */
    public array $conversations = [];

    public ?int $nonAffecteId = null;

    public function __construct(
        public readonly ImportRun $run,
        public readonly SourceLegacy $source,
        public readonly Anonymiseur $anonymiseur,
        public readonly bool $anonymise,
        public readonly bool $miseAJour,
        public readonly bool $simulation,
        public readonly int $lot,
        public readonly ?string $dossierPhotos,
    ) {}

    public function compter(string $table, string $issue): void
    {
        $this->stats[$table][$issue] = ($this->stats[$table][$issue] ?? 0) + 1;
    }

    public function lire(string $table, int $id = 0): void
    {
        $this->sommesIds[$table] = ($this->sommesIds[$table] ?? 0) + $id;
        $this->stats[$table]['lus'] = ($this->stats[$table]['lus'] ?? 0) + 1;
    }

    /** @param list<string> $colonnes noms de colonnes concernées (jamais de valeurs) */
    public function anomalie(string $table, ?int $idLegacy, string $code, GraviteAnomalie $gravite, string $message, array $colonnes = []): void
    {
        $this->anomalies[$code][$gravite->value] = ($this->anomalies[$code][$gravite->value] ?? 0) + 1;

        $anomalie = new ImportAnomalie;
        $anomalie->forceFill([
            'run_id' => $this->run->id,
            'table_legacy' => $table,
            'id_legacy' => $idLegacy,
            'code' => $code,
            'gravite' => $gravite,
            'message' => Str::limit($message, 480, ''),
            'donnees' => $colonnes === [] ? null : $colonnes,
        ])->save();
    }

    public function nonRepris(string $champ): void
    {
        $this->champsNonRepris[$champ] = ($this->champsNonRepris[$champ] ?? 0) + 1;
    }

    public function mapping(string $table, int $id): ?ImportMapping
    {
        $cle = $table.':'.$id;
        if (! array_key_exists($cle, $this->cacheMappings)) {
            $this->cacheMappings[$cle] = ImportMapping::query()->where('table_legacy', $table)->where('id_legacy', $id)->first();
        }

        return $this->cacheMappings[$cle];
    }

    public function modeleId(string $table, mixed $idLegacy): ?int
    {
        if ($idLegacy === null || $idLegacy === '' || ! is_numeric($idLegacy)) {
            return null;
        }

        return $this->mapping($table, (int) $idLegacy)?->modele_id;
    }

    public function enregistrerMapping(string $table, int $idLegacy, string $modeleType, ?int $modeleId, string $empreinte, bool $cree = true): void
    {
        $mapping = new ImportMapping;
        $mapping->forceFill([
            'run_id' => $this->run->id,
            'table_legacy' => $table,
            'id_legacy' => $idLegacy,
            'modele_type' => $modeleType,
            'modele_id' => $modeleId,
            'modele_cree' => $cree,
            'empreinte' => $empreinte,
        ])->save();
        $this->cacheMappings[$table.':'.$idLegacy] = $mapping;
    }

    /** Objet créé sans ligne legacy (compte « Non affecté », texte de consentement historique…), tracé pour le retour arrière. */
    public function enregistrerDerive(string $nature, string $modeleType, int $modeleId): void
    {
        if (ImportMapping::query()->where('table_legacy', '~'.$nature)->where('id_legacy', $modeleId)->exists()) {
            return;
        }
        $this->enregistrerMapping('~'.$nature, $modeleId, $modeleType, $modeleId, hash('sha256', $nature.$modeleId));
    }

    /** @param array<string, mixed> $ligne */
    public function empreinteLigne(array $ligne): string
    {
        ksort($ligne);

        return hash('sha256', (string) json_encode($ligne, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR));
    }

    /** Compte système rattachant les victimes dont le pair est introuvable (statut archivé, rôle pair, aucun mot de passe). */
    public function utilisateurNonAffecte(): int
    {
        if ($this->nonAffecteId !== null) {
            return $this->nonAffecteId;
        }
        $user = User::withTrashed()->where('email', 'non-affecte@import.invalid')->first();
        if ($user === null) {
            $user = new User(['prenom' => 'Non', 'nom' => 'affecté']);
            $user->forceFill(['email' => 'non-affecte@import.invalid', 'statut' => StatutUtilisateur::Archive])->save();
            $user->assignRole('pair');
            $this->enregistrerDerive('non_affecte', 'users', $user->id);
        }

        return $this->nonAffecteId = $user->id;
    }

    /** Version de texte rattachée aux consentements importés : non démontrés, à régulariser (RG-015). */
    public function texteConsentementLegacy(): int
    {
        $texte = TexteConsentement::query()->where('version', 'import-legacy')->first();
        if ($texte === null) {
            $texte = new TexteConsentement;
            $texte->forceFill([
                'version' => 'import-legacy',
                'type' => TypeTexteConsentement::Legacy,
                'contenu' => 'Consentement antérieur à la mise en place d\'un texte versionné : non démontré, à régulariser.',
                'publie_le' => now(),
                'actif' => false,
            ])->save();
            $this->enregistrerDerive('texte_consentement', 'textes_consentement', $texte->id);
        }

        return $texte->id;
    }

    /** Copie une photo vers le disque privé sous un nom généré. Jamais en simulation ni en anonymisation. */
    public function copierPhoto(mixed $nom, string $table, int $id): ?string
    {
        $nom = Normaliseur::nomPhoto($nom);
        if ($nom === null || $this->anonymise || $this->dossierPhotos === null) {
            return null;
        }
        $source = rtrim($this->dossierPhotos, '/\\').DIRECTORY_SEPARATOR.$nom;
        if (! is_file($source) || @getimagesize($source) === false) {
            $this->anomalie($table, $id, 'fichier_manquant', GraviteAnomalie::Info, 'Photo absente ou illisible : non copiée.');

            return null;
        }
        if ($this->simulation) {
            return null;
        }
        $chemin = 'photos/'.Str::ulid().'.'.strtolower(pathinfo($nom, PATHINFO_EXTENSION));
        $flux = fopen($source, 'rb');
        Storage::disk('local')->put($chemin, $flux === false ? '' : $flux);
        if (is_resource($flux)) {
            fclose($flux);
        }

        return $chemin;
    }
}
