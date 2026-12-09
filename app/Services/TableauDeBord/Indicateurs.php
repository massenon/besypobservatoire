<?php

declare(strict_types=1);

namespace App\Services\TableauDeBord;

use DateTimeInterface;

/**
 * Résultat du calcul du tableau de bord : uniquement des effectifs et des références de cas (jamais de donnée chiffrée ni nominative).
 * Les listes portent des identifiants publics (ulid) et des libellés prêts à afficher.
 */
final readonly class Indicateurs
{
    /**
     * @param  array<string, int>  $parStatut  valeur de statut => effectif (tous les statuts, zéros compris)
     * @param  array<int, array{ulid: string, numero: string, statut: string, categorie: string, date: string}>  $derniersCas
     * @param  array<int, array{ulid: string, numero: string, statut: string, jours: int}>  $casARelancer
     * @param  array<int, array{ulid: string, numero: string, date: string, auteur: string}>  $derniersSuivis
     * @param  array{libelles: array<int, string>, valeurs: array<int, int>, serie: string}|null  $mois
     * @param  array<int, string>  $adminsSansDoubleFacteurNoms  noms : renseignés pour le super administrateur seulement
     */
    public function __construct(
        public string $zone,
        public int $victimes,
        public array $parStatut,
        public int $closCeMois,
        public int $aRelancerTotal,
        public int $seuilRelanceJours,
        public array $casARelancer,
        public array $derniersCas,
        public int $suivisCeMois,
        public array $derniersSuivis,
        public int $pairsActifs,
        public int $demandesEnAttente,
        public int $demandesDroitsEchues,
        public int $demandesDroitsProches,
        public int $adminsSansDoubleFacteur,
        public array $adminsSansDoubleFacteurNoms,
        public ?array $mois,
        public int $messagesNonLus,
        public DateTimeInterface $calculeLe,
    ) {}

    public function cas(string $statut): int
    {
        return $this->parStatut[$statut] ?? 0;
    }

    public function totalCas(): int
    {
        return array_sum($this->parStatut);
    }
}
