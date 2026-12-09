<?php

declare(strict_types=1);

namespace App\Services\Exports;

use App\Domain\Enums\FormatExport;
use App\Models\Cas;
use App\Models\User;

/**
 * Liste des cas (EX-CAS, permission `cas.exporter`) : numéro, code de la personne, statut, catégorie, violence, services, pair, dates.
 * Jamais le récit, les mesures de protection, le signalement ni le nom de la personne. Périmètre : `Cas::visiblePar`.
 * Lecture par paquets de 500 (lazyById) : mémoire bornée quel que soit le nombre de lignes.
 */
final class SourceListeCas implements SourceExport
{
    /** @param array<string, mixed> $filtres */
    public function __construct(private readonly User $acteur, private readonly array $filtres = []) {}

    public function code(): string
    {
        return 'liste.cas';
    }

    public function titre(): string
    {
        return 'Liste des cas';
    }

    public function perimetre(): string
    {
        return $this->acteur->estAdmin() ? 'Tous les cas (hors corbeille)' : 'Vos cas (hors corbeille)';
    }

    public function colonnes(): array
    {
        return ['Numéro', 'Code de la personne', 'Statut', 'Catégorie', 'Type de violence', 'Services', 'Pair responsable', 'Date des faits', 'Ouvert le', 'Clos le', 'Sans consentement actif'];
    }

    public function lignes(): iterable
    {
        $q = Cas::query()->visiblePar($this->acteur)
            ->with(['victime:id,code', 'categorie:id,libelle', 'typeViolence:id,libelle', 'typesService:id,libelle', 'pairResponsable:id,prenom,nom']);
        foreach ($q->lazyById(500, 'cas.id', 'id') as $cas) {
            yield [
                $cas->numero,
                $cas->victime->code,
                $cas->statut->libelle(),
                $cas->categorie->libelle,
                $cas->typeViolence->libelle,
                $cas->typesService->pluck('libelle')->implode(' ; '),
                $cas->pairResponsable->nomComplet(),
                $cas->date_faits->format('Y-m-d'),
                $cas->ouvert_le->format('Y-m-d'),
                $cas->clos_le?->format('Y-m-d') ?? '',
                $cas->sans_consentement ? 'oui' : 'non',
            ];
        }
    }

    public function formats(): array
    {
        return [FormatExport::Xlsx, FormatExport::Csv];
    }

    public function notes(): array
    {
        return ['Aucun récit ni nom de personne dans cet export.'];
    }

    public function filtres(): array
    {
        return $this->filtres;
    }
}
