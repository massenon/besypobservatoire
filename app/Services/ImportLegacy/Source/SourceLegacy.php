<?php

declare(strict_types=1);

namespace App\Services\ImportLegacy\Source;

/** Accès en lecture seule aux tables de la base legacy, quelle que soit leur provenance (dump SQL ou schéma déjà chargé). */
interface SourceLegacy
{
    /** @return list<string>|null noms des colonnes de la table, ou null si la table est absente */
    public function colonnes(string $table): ?array;

    /**
     * @return iterable<int, array<string, mixed>> lignes indexées par nom de colonne (colonnes absentes de l'INSERT : non définies)
     */
    public function lignes(string $table): iterable;

    /** Empreinte SHA-256 de la source (fichier du dump), enregistrée avec l'exécution ; jamais son contenu. */
    public function empreinte(): string;
}
