<?php

declare(strict_types=1);

namespace App\Services\Exports;

use App\Domain\Enums\FormatExport;

/**
 * Contenu d'un export : un titre, des colonnes et des lignes produites à la demande (flux : la mémoire ne dépend pas du nombre de lignes).
 * Une source ne renvoie JAMAIS de récit, de nom, d'adresse ni de champ chiffré sensible (sauf option réservée, voir SourceListeVictimes).
 */
interface SourceExport
{
    /** Identifiant du rapport ou de la liste, tel qu'écrit dans le journal d'export (`exports.rapport`). */
    public function code(): string;

    public function titre(): string;

    /** Texte de périmètre rappelé dans le fichier et dans la boîte de confirmation. */
    public function perimetre(): string;

    /** @return list<string> */
    public function colonnes(): array;

    /** @return iterable<list<int|float|string|null>> */
    public function lignes(): iterable;

    /** @return list<FormatExport> */
    public function formats(): array;

    /**
     * Notes de bas de tableau (seuil de confidentialité, définitions).
     *
     * @return list<string>
     */
    public function notes(): array;

    /**
     * Filtres appliqués, sans donnée personnelle (journal).
     *
     * @return array<string, mixed>
     */
    public function filtres(): array;
}
