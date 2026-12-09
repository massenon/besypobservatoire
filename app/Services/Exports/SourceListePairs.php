<?php

declare(strict_types=1);

namespace App\Services\Exports;

use App\Domain\Enums\FormatExport;
use App\Domain\Enums\StatutCas;
use App\Models\User;

/** Liste des pairs (permission `pairs.exporter`) : identité professionnelle, ville, statut, charge. Ni e-mail, ni téléphone, ni mot de passe. */
final class SourceListePairs implements SourceExport
{
    public function code(): string
    {
        return 'liste.pairs';
    }

    public function titre(): string
    {
        return 'Liste des pairs éducateurs';
    }

    public function perimetre(): string
    {
        return 'Tous les pairs éducateurs';
    }

    public function colonnes(): array
    {
        return ['Prénom', 'Nom', 'Ville', 'Statut', 'Personnes accompagnées', 'Cas non terminés', 'Inscrit le', 'Dernière activité'];
    }

    public function lignes(): iterable
    {
        $q = User::query()->pairs()->withCount([
            'victimesReferent as victimes_count',
            'casResponsable as cas_ouverts_count' => fn ($c) => $c->whereIn('statut', StatutCas::valeursNonFinales()),
        ]);
        foreach ($q->lazyById(500, 'users.id', 'id') as $p) {
            yield [
                $p->prenom, $p->nom, $p->ville ?? '', $p->statut->libelle(), (int) $p->getAttribute('victimes_count'), (int) $p->getAttribute('cas_ouverts_count'),
                $p->created_at?->format('Y-m-d') ?? '', $p->last_seen_at?->format('Y-m-d') ?? '',
            ];
        }
    }

    public function formats(): array
    {
        return [FormatExport::Xlsx, FormatExport::Csv];
    }

    public function notes(): array
    {
        return ['Aucune coordonnée (e-mail, téléphone) dans cet export.'];
    }

    public function filtres(): array
    {
        return [];
    }
}
