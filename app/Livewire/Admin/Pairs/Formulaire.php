<?php

declare(strict_types=1);

namespace App\Livewire\Admin\Pairs;

use App\Actions\Pairs\CreerPair;
use App\Actions\Pairs\ModifierPair;
use App\Domain\Enums\Genre;
use App\Livewire\Forms\PairForm;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/** SCR-PAI-02 : création / invitation d'un pair et modification (page plein écran : formulaire long). */
#[Layout('layouts.app')]
#[Title('Pair éducateur')]
class Formulaire extends Component
{
    use AuthorizesRequests;

    public PairForm $form;

    #[Locked]
    public ?string $ulid = null;

    public function mount(?string $pair = null): void
    {
        if ($pair === null) {
            $this->authorize('create', User::class);

            return;
        }
        $cible = $this->trouver($pair);
        $this->authorize('update', $cible);
        $this->ulid = $cible->ulid;
        $this->form->editeId = $cible->id;
        $this->form->fill([
            'prenom' => $cible->prenom, 'nom' => $cible->nom, 'email' => $cible->email, 'telephone' => (string) $cible->telephone,
            'genre' => $cible->genre->value, 'ville' => (string) $cible->ville, 'pays' => (string) $cible->pays, 'adresse' => (string) $cible->adresse,
        ]);
    }

    public function enregistrer(CreerPair $creer, ModifierPair $modifier): void
    {
        $acteur = auth()->user();
        abort_if($acteur === null, 401);

        if ($this->ulid === null) {
            $this->authorize('create', User::class);
        } else {
            $cible = $this->trouver($this->ulid);
            $this->authorize('update', $cible);
            $this->form->editeId = $cible->id;
        }

        try {
            $donnees = $this->form->valider();
        } catch (ValidationException $e) {
            $this->dispatch('focus-erreur');
            $this->dispatch('toast', type: 'warning', message: 'Certains champs sont à corriger.');

            throw $e;
        }

        if (isset($cible)) {
            $modifier->handle($cible, $donnees, $acteur);
            session()->flash('toast', ['type' => 'success', 'message' => 'Les modifications ont été enregistrées.']);
            $this->redirectRoute('admin.pairs.show', ['pair' => $cible->ulid], navigate: true);

            return;
        }

        $pair = $creer->handle($donnees, $acteur);
        session()->flash('toast', ['type' => 'success', 'message' => "{$pair->nomComplet()} est invité(e) : un e-mail d'activation vient d'être envoyé."]);
        $this->redirectRoute('admin.pairs.show', ['pair' => $pair->ulid], navigate: true);
    }

    public function render(): View
    {
        $edition = $this->ulid !== null;

        return view('livewire.admin.pairs.formulaire', ['edition' => $edition, 'genres' => Genre::cases()])
            ->layout('layouts.app', ['title' => $edition ? 'Modifier un pair' : 'Inviter un pair', 'breadcrumb' => [
                ['label' => 'Tableau de bord', 'url' => route('tableau-de-bord')],
                ['label' => 'Administration', 'url' => route('admin.tableau-de-bord')],
                ['label' => 'Pairs éducateurs', 'url' => route('admin.pairs.index')],
                ['label' => $edition ? 'Modifier' : 'Inviter un pair'],
            ]]);
    }

    private function trouver(string $ulid): User
    {
        return User::query()->pairs()->with('roles')->where('ulid', $ulid)->firstOrFail();
    }
}
