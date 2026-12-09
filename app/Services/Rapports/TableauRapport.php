<?php

declare(strict_types=1);

namespace App\Services\Rapports;

/**
 * Résultat d'un rapport : colonnes, lignes (libellé + valeurs entières ou null = masquée par le seuil de confidentialité),
 * ligne de totaux et série pour le graphique. Les cellules masquées s'affichent « < N » partout (écran, XLSX, CSV, PDF).
 */
final readonly class TableauRapport
{
    /**
     * @param  list<string>  $colonnes  libellés ; la première colonne porte les libellés de ligne
     * @param  list<array{libelle: string, valeurs: array<int, int|float|null>}>  $lignes
     * @param  array<int, int|float|null>  $totaux  une valeur par colonne de données ; null = masquée
     * @param  array<int, int|float|null>  $serie  valeurs du graphique (colonne choisie), alignées sur les lignes
     * @param  list<string>  $notes
     */
    public function __construct(
        public string $titre,
        public string $legende,
        public array $colonnes,
        public array $lignes,
        public array $totaux,
        public array $serie,
        public string $libelleSerie,
        public int $seuilMasquage,
        public bool $masque,
        public array $notes = [],
    ) {}

    public function aDesDonnees(): bool
    {
        foreach ($this->lignes as $ligne) {
            foreach ($ligne['valeurs'] as $v) {
                if ($v === null || $v > 0) {
                    return true;
                }
            }
        }

        return false;
    }

    public function afficher(int|float|null $valeur, bool $pourcentage = false): string
    {
        if ($valeur === null) {
            return '< '.$this->seuilMasquage;
        }

        return $pourcentage ? number_format((float) $valeur, 1, ',', ' ').' %' : number_format((float) $valeur, 0, ',', ' ');
    }

    /** Une colonne « Part » est exprimée en pourcentage. */
    public function estPourcentage(int $indexColonne): bool
    {
        return str_starts_with($this->colonnes[$indexColonne + 1] ?? '', 'Part');
    }

    public function nombreLignes(): int
    {
        return count($this->lignes);
    }

    /**
     * Lignes à plat pour les exports : libellé + valeurs (nombres bruts, « < N » pour une cellule masquée, « — » pour une part
     * masquée), puis la ligne de totaux.
     *
     * @return list<list<int|float|string>>
     */
    public function lignesExport(): array
    {
        $sortie = [];
        foreach ($this->lignes as $ligne) {
            $sortie[] = [$ligne['libelle'], ...$this->valeursExport($ligne['valeurs'])];
        }
        if ($this->totaux !== []) {
            $sortie[] = ['Total', ...$this->valeursExport($this->totaux)];
        }

        return $sortie;
    }

    /**
     * @param  array<int, int|float|null>  $valeurs
     * @return list<int|float|string>
     */
    private function valeursExport(array $valeurs): array
    {
        $sortie = [];
        foreach ($valeurs as $i => $v) {
            $sortie[] = $v === null ? ($this->estPourcentage($i) ? '—' : '< '.$this->seuilMasquage) : ($this->estPourcentage($i) ? round((float) $v, 1) : $v);
        }

        return $sortie;
    }
}
