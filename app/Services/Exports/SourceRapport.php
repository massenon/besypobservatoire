<?php

declare(strict_types=1);

namespace App\Services\Exports;

use App\Domain\Enums\FormatExport;
use App\Domain\Enums\TypeRapport;
use App\Services\Rapports\FiltresRapport;
use App\Services\Rapports\TableauRapport;

/** Export d'un des six rapports : les cellules masquées par le seuil de confidentialité le restent dans le fichier. */
final class SourceRapport implements SourceExport
{
    public function __construct(
        private readonly TypeRapport $type,
        private readonly TableauRapport $tableau,
        private readonly FiltresRapport $filtres,
    ) {}

    public function tableau(): TableauRapport
    {
        return $this->tableau;
    }

    public function code(): string
    {
        return 'rapport.'.$this->type->value;
    }

    public function titre(): string
    {
        return $this->tableau->titre;
    }

    public function perimetre(): string
    {
        return $this->filtres->libellePeriode();
    }

    public function colonnes(): array
    {
        return $this->tableau->colonnes;
    }

    public function lignes(): iterable
    {
        return $this->tableau->lignesExport();
    }

    public function formats(): array
    {
        return FormatExport::cases();
    }

    public function notes(): array
    {
        return $this->tableau->notes;
    }

    public function filtres(): array
    {
        return $this->filtres->pourJournal();
    }
}
