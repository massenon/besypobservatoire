<?php

declare(strict_types=1);

namespace App\Domain\Rules;

use App\Domain\Enums\StatutCas;

/**
 * Machine d'états d'un cas (RG-022), isolée de tout accès aux données :
 * ouvert -> en_cours -> transmis ; ouvert|en_cours|transmis -> clos ; clos -> en_cours (réouverture, administrateur, motif).
 */
final class TransitionsStatutCas
{
    /** @var array<string, list<StatutCas>> */
    private const AUTORISEES = [
        'ouvert' => [StatutCas::EnCours, StatutCas::Clos],
        'en_cours' => [StatutCas::Transmis, StatutCas::Clos],
        'transmis' => [StatutCas::Clos],
        'clos' => [StatutCas::EnCours],
    ];

    /** @return list<StatutCas> */
    public static function depuis(StatutCas $statut): array
    {
        return self::AUTORISEES[$statut->value];
    }

    public static function permise(StatutCas $de, StatutCas $vers): bool
    {
        return in_array($vers, self::depuis($de), true);
    }

    /** Réouvrir = quitter l'état clos. */
    public static function estReouverture(StatutCas $de, StatutCas $vers): bool
    {
        return $de === StatutCas::Clos && $vers !== StatutCas::Clos;
    }

    /** Le motif est obligatoire pour clore et pour rouvrir. */
    public static function motifObligatoire(StatutCas $de, StatutCas $vers): bool
    {
        return $vers === StatutCas::Clos || self::estReouverture($de, $vers);
    }
}
