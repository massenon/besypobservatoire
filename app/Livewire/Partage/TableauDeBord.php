<?php

declare(strict_types=1);

namespace App\Livewire\Partage;

use App\Domain\Enums\StatutCas;
use App\Services\TableauDeBord\ServiceTableauDeBord;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * SCR-DSH-01 (administrateur) et SCR-DSH-02 (pair) : un seul composant, deux vues selon le rôle. Les compteurs sont calculés avec le
 * périmètre des listes vers lesquelles ils renvoient (`ServiceTableauDeBord`) ; un pair ne voit jamais de total global.
 */
#[Layout('layouts.app', ['breadcrumb' => [['label' => 'Tableau de bord']]])]
#[Title('Tableau de bord')]
class TableauDeBord extends Component
{
    use AuthorizesRequests;

    public function mount(): void
    {
        $this->authorize('tableau_bord.voir');
    }

    /** Recalcule les indicateurs à la demande (aucun cache : la valeur affichée est celle de l'instant). */
    public function actualiser(): void
    {
        $this->dispatch('toast', type: 'success', message: 'Indicateurs actualisés.');
    }

    public function render(): View
    {
        $user = auth()->user();
        abort_if($user === null, 403);
        $indicateurs = app(ServiceTableauDeBord::class)->calculer($user);

        return view('livewire.partage.tableau-de-bord', [
            'user' => $user,
            'i' => $indicateurs,
            'estAdmin' => $indicateurs->zone === 'admin',
            'zone' => $indicateurs->zone,
            'statuts' => StatutCas::cases(),
        ]);
    }
}
