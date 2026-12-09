<?php

declare(strict_types=1);

namespace App\Livewire\Partage;

use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Tableau de bord de la phase 0 : coquille vide (les indicateurs arrivent en phase 8). */
#[Layout('layouts.app', ['breadcrumb' => [['label' => 'Tableau de bord']]])]
#[Title('Tableau de bord')]
class TableauDeBord extends Component
{
    public function mount(): void
    {
        $this->authorize('tableau_bord.voir');
    }

    public function render(): View
    {
        return view('livewire.partage.tableau-de-bord', ['user' => auth()->user()]);
    }
}
