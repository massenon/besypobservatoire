<?php

declare(strict_types=1);

namespace App\Services\Exports;

use App\Domain\Enums\FormatExport;
use App\Models\User;
use App\Models\Victime;

/**
 * Liste des personnes accompagnées (EX-VIC-07, permission `victimes.exporter`) : code, genre, tranche d'âge, pays, ville, pair référent,
 * nombre de cas. Ni nom, ni téléphone, ni e-mail, ni adresse. L'orientation sexuelle et l'identité de genre (champs chiffrés sensibles)
 * ne sortent qu'avec la permission `victimes.exporter_donnees_sensibles` ET l'option explicite, jamais pour un mineur (valeurs vides).
 */
final class SourceListeVictimes implements SourceExport
{
    public function __construct(private readonly User $acteur, private readonly bool $sensibles = false) {}

    public function code(): string
    {
        return 'liste.victimes';
    }

    public function titre(): string
    {
        return 'Liste des personnes accompagnées';
    }

    public function perimetre(): string
    {
        return $this->acteur->estAdmin() ? 'Toutes les personnes (hors corbeille)' : 'Vos personnes (hors corbeille)';
    }

    public function sensibles(): bool
    {
        return $this->sensibles && $this->acteur->can('victimes.exporter_donnees_sensibles');
    }

    public function colonnes(): array
    {
        $c = ['Code', 'Genre', 'Tranche d\'âge', 'Pays', 'Ville', 'Pair référent', 'Nombre de cas', 'Enregistrée le'];

        return $this->sensibles() ? [...$c, 'Orientation sexuelle', 'Identité de genre'] : $c;
    }

    public function lignes(): iterable
    {
        $q = Victime::query()->visiblePar($this->acteur)->with('pairReferent:id,prenom,nom')->withCount('cas');
        foreach ($q->lazyById(500, 'victimes.id', 'id') as $v) {
            $ligne = [
                $v->code, $v->genre->libelle(), $v->tranche_age->value, $v->pays ?? '', $v->ville ?? '',
                $v->pairReferent->nomComplet(), (int) $v->cas_count, $v->created_at?->format('Y-m-d') ?? '',
            ];
            if ($this->sensibles()) {
                $ligne[] = $v->estMineur() ? '' : ($v->orientation_sexuelle ?? '');
                $ligne[] = $v->estMineur() ? '' : ($v->identite_genre ?? '');
            }
            yield $ligne;
        }
    }

    public function formats(): array
    {
        return [FormatExport::Xlsx, FormatExport::Csv];
    }

    public function notes(): array
    {
        return [$this->sensibles() ? 'Contient des données sensibles (orientation, identité de genre) : à manipuler avec le plus grand soin.' : 'Aucun nom ni coordonnée dans cet export.'];
    }

    public function filtres(): array
    {
        return ['donnees_sensibles' => $this->sensibles()];
    }
}
