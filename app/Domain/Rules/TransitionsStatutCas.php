<?php

declare(strict_types=1);

namespace App\Domain\Rules;

use App\Domain\Enums\StatutCas;

/**
 * Machine d'états d'un cas (RG-022, D-44), isolée de tout accès aux données.
 * - ouvert -> en_cours | en_attente | oriente | (statuts finaux) ; en_cours -> transmis | en_attente | oriente | (statuts finaux) ;
 * - en_attente et oriente (intermédiaires) reviennent à en_cours et peuvent aller vers un statut final ; transmis -> statuts finaux ;
 * - un statut FINAL (voir `StatutCas::finalite()`) ne permet que la réouverture vers en_cours (administrateur, motif).
 */
final class TransitionsStatutCas
{
    /** @return list<StatutCas> */
    public static function depuis(StatutCas $statut): array
    {
        $finaux = StatutCas::finaux();

        if ($statut->estFinal()) {
            return [StatutCas::EnCours];
        }

        $intermediaires = match ($statut) {
            StatutCas::Ouvert => [StatutCas::EnCours, StatutCas::EnAttente, StatutCas::Oriente],
            StatutCas::EnCours => [StatutCas::Transmis, StatutCas::EnAttente, StatutCas::Oriente],
            StatutCas::EnAttente => [StatutCas::EnCours, StatutCas::Oriente],
            StatutCas::Oriente => [StatutCas::EnCours, StatutCas::EnAttente],
            default => [],
        };

        return [...$intermediaires, ...$finaux];
    }

    public static function permise(StatutCas $de, StatutCas $vers): bool
    {
        return in_array($vers, self::depuis($de), true);
    }

    /** Réouvrir = quitter un statut final pour un statut non final. */
    public static function estReouverture(StatutCas $de, StatutCas $vers): bool
    {
        return $de->estFinal() && ! $vers->estFinal();
    }

    /** Le motif est obligatoire pour entrer dans un statut final et pour rouvrir. */
    public static function motifObligatoire(StatutCas $de, StatutCas $vers): bool
    {
        return $vers->estFinal() || self::estReouverture($de, $vers);
    }
}
