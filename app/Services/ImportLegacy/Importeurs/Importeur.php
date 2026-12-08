<?php

declare(strict_types=1);

namespace App\Services\ImportLegacy\Importeurs;

use App\Domain\Enums\GraviteAnomalie;
use App\Services\ImportLegacy\ContexteImport;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Squelette d'import d'une table legacy : lecture par lots, une transaction par lot et par ligne, idempotence par
 * empreinte de ligne (`import_mappings`). Une erreur de ligne devient une anomalie et n'interrompt pas l'import.
 */
abstract class Importeur
{
    /** Nom de la table legacy. */
    abstract public function table(): string;

    /** Colonne identifiant dans la table legacy. */
    abstract protected function cle(): string;

    /** @return list<string> colonnes attendues (une colonne absente est une anomalie, pas un arrêt) */
    abstract protected function colonnesAttendues(): array;

    /** @return class-string<Model> */
    abstract protected function modele(): string;

    /**
     * Attributs du modèle cible, ou null si la ligne est ignorée (l'anomalie est alors déjà enregistrée).
     *
     * @param  array<string, mixed>  $ligne
     * @return array<string, mixed>|null
     */
    abstract protected function attributs(ContexteImport $ctx, array $ligne, int $id, ?Model $existant): ?array;

    /** @return list<string> attributs jamais réécrits par `--update` (valeurs générées ou modifiées dans l'application) */
    protected function champsFiges(): array
    {
        return [];
    }

    /** @param array<string, mixed> $ligne */
    protected function apresEnregistrement(ContexteImport $ctx, array $ligne, Model $modele, bool $cree): void {}

    protected function preparer(ContexteImport $ctx): void {}

    /**
     * Modèle déjà présent auquel rattacher la ligne sans en créer un (doublon de libellé, valeur déjà semée).
     *
     * @param  array<string, mixed>  $ligne
     */
    protected function fusionner(ContexteImport $ctx, array $ligne, int $id): ?Model
    {
        return null;
    }

    /**
     * @return iterable<int, array<string, mixed>>
     */
    protected function lignes(ContexteImport $ctx): iterable
    {
        return $ctx->source->lignes($this->table());
    }

    final public function executer(ContexteImport $ctx): void
    {
        $colonnes = $ctx->source->colonnes($this->table());
        if ($colonnes === null) {
            $ctx->anomalie($this->table(), null, 'table_absente', GraviteAnomalie::Avertissement, 'Table absente du dump : ignorée.');

            return;
        }
        foreach (array_diff($this->colonnesAttendues(), $colonnes) as $manquante) {
            $ctx->anomalie($this->table(), null, 'colonne_absente', GraviteAnomalie::Avertissement, 'Colonne attendue absente : valeur par défaut utilisée.', [$manquante]);
        }
        $this->preparer($ctx);

        $lot = [];
        foreach ($this->lignes($ctx) as $ligne) {
            $lot[] = $ligne;
            if (count($lot) >= $ctx->lot) {
                $this->traiterLot($ctx, $lot);
                $lot = [];
            }
        }
        if ($lot !== []) {
            $this->traiterLot($ctx, $lot);
        }
    }

    /** @param list<array<string, mixed>> $lot */
    private function traiterLot(ContexteImport $ctx, array $lot): void
    {
        DB::transaction(function () use ($ctx, $lot): void {
            foreach ($lot as $ligne) {
                $this->traiterLigne($ctx, $ligne);
            }
        });
    }

    /** @param array<string, mixed> $ligne */
    private function traiterLigne(ContexteImport $ctx, array $ligne): void
    {
        $id = (int) ($ligne[$this->cle()] ?? 0);
        $ctx->lire($this->table(), max($id, 0));

        try {
            $issue = DB::transaction(fn (): string => $this->traiter($ctx, $ligne, $id));
        } catch (Throwable $e) {
            $issue = 'erreurs';
            $ctx->anomalie($this->table(), $id ?: null, 'erreur_ligne', GraviteAnomalie::Erreur, 'Ligne non importée : '.class_basename($e).'.');
        }
        $ctx->compter($this->table(), $issue);
    }

    /** @param array<string, mixed> $ligne */
    private function traiter(ContexteImport $ctx, array $ligne, int $id): string
    {
        if ($id <= 0) {
            $ctx->anomalie($this->table(), null, 'identifiant_invalide', GraviteAnomalie::Erreur, 'Ligne sans identifiant valide : ignorée.');

            return 'ignores';
        }
        $empreinte = $ctx->empreinteLigne($ligne);
        $mapping = $ctx->mapping($this->table(), $id);

        if ($mapping !== null) {
            if ($mapping->empreinte === $empreinte) {
                return 'inchanges';
            }
            if (! $ctx->miseAJour) {
                return 'modifies_ignores';
            }
            $modele = $mapping->modele_cree && $mapping->modele_id !== null ? $this->modele()::withoutGlobalScopes()->find($mapping->modele_id) : null;
            if ($modele === null) {
                return 'modifies_ignores';
            }
            $attributs = $this->attributs($ctx, $ligne, $id, $modele);
            if ($attributs === null) {
                return 'ignores';
            }
            $modele->forceFill(array_diff_key($attributs, array_flip($this->champsFiges())))->save();
            $this->apresEnregistrement($ctx, $ligne, $modele, false);
            $mapping->forceFill(['empreinte' => $empreinte])->save();

            return 'mis_a_jour';
        }

        $existant = $this->fusionner($ctx, $ligne, $id);
        if ($existant !== null) {
            $ctx->enregistrerMapping($this->table(), $id, $existant->getTable(), (int) $existant->getKey(), $empreinte, false);

            return 'fusionnes';
        }

        $attributs = $this->attributs($ctx, $ligne, $id, null);
        if ($attributs === null) {
            return 'ignores';
        }
        $classe = $this->modele();
        $modele = new $classe;
        $modele->forceFill($attributs)->save();
        $this->apresEnregistrement($ctx, $ligne, $modele, true);
        $ctx->enregistrerMapping($this->table(), $id, $modele->getTable(), (int) $modele->getKey(), $empreinte);

        return 'crees';
    }
}
