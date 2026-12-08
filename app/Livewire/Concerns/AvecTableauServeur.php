<?php

declare(strict_types=1);

namespace App\Livewire\Concerns;

use Livewire\Attributes\Url;
use Livewire\WithPagination;

/**
 * État commun des listes serveur (STRICT_RESPECT_PAGE_STRUCTURE §3) : recherche, tri par colonne en liste blanche, pagination ;
 * tout vit dans l'URL. Le composant fournit `colonnesTriables()`.
 */
trait AvecTableauServeur
{
    use WithPagination;

    #[Url(as: 'q', except: '')]
    public string $recherche = '';

    #[Url(except: 'nom')]
    public string $tri = 'nom';

    #[Url(except: 'asc')]
    public string $sens = 'asc';

    /** @return list<string> */
    abstract protected function colonnesTriables(): array;

    public function trier(string $colonne): void
    {
        if (! in_array($colonne, $this->colonnesTriables(), true)) {
            return;
        }
        $this->sens = $this->tri === $colonne && $this->sens === 'asc' ? 'desc' : 'asc';
        $this->tri = $colonne;
        $this->resetPage();
    }

    public function updatedRecherche(): void
    {
        $this->recherche = mb_substr(trim($this->recherche), 0, 100);
        $this->resetPage();
    }

    protected function normaliserTri(): void
    {
        if (! in_array($this->tri, $this->colonnesTriables(), true)) {
            $this->tri = $this->colonnesTriables()[0];
        }
        if (! in_array($this->sens, ['asc', 'desc'], true)) {
            $this->sens = 'asc';
        }
    }

    /** Valeur `aria-sort` d'un en-tête. */
    public function ariaSort(string $colonne): string
    {
        return $this->tri === $colonne ? ($this->sens === 'asc' ? 'ascending' : 'descending') : 'none';
    }

    /** Motif LIKE sans caractère joker injecté par l'utilisateur. */
    protected function motifLike(string $terme): string
    {
        return '%'.addcslashes($terme, '%_\\').'%';
    }
}
