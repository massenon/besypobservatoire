<?php

declare(strict_types=1);

namespace App\Livewire\Admin\Demandes;

use App\Actions\Auth\AdresseNonVerifiee;
use App\Actions\Auth\DemandeDejaTraitee;
use App\Actions\Auth\ReautoriserDemandeInscription;
use App\Actions\Auth\TraiterDemandeInscription;
use App\Domain\Enums\DecisionDemande;
use App\Models\DemandeAcces;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** Demandes d'inscription des pairs : liste, approbation, refus avec motif. */
#[Layout('layouts.app')]
#[Title('Demandes d\'inscription')]
class Index extends Component
{
    use AuthorizesRequests, WithPagination;

    private const FILTRES = ['en_attente', 'traitees', 'toutes'];

    #[Url(as: 'statut', except: 'en_attente')]
    public string $filtre = 'en_attente';

    /** ULID du compte visé par la fenêtre ouverte. */
    #[Locked]
    public ?string $cible = null;

    #[Locked]
    public string $action = '';

    public string $motif = '';

    public function mount(): void
    {
        $this->authorize('viewAny', DemandeAcces::class);
        $this->normaliserFiltre();
    }

    public function filtrer(string $filtre): void
    {
        $this->filtre = $filtre;
        $this->normaliserFiltre();
        $this->resetPage();
    }

    public function demander(string $ulid, string $action): void
    {
        if (! in_array($action, ['approuver', 'refuser'], true)) {
            abort(422);
        }
        $demande = $this->trouver($ulid);
        $this->authorize('traiter', $demande);

        $this->resetValidation();
        $this->motif = '';
        $this->action = $action;
        $this->cible = $ulid;
    }

    public function reautoriser(string $ulid, ReautoriserDemandeInscription $reautoriser): void
    {
        $demande = $this->trouver($ulid);
        $this->authorize('reautoriser', $demande);
        $admin = auth()->user();
        abort_if($admin === null, 401);

        $reautoriser->handle($demande, $admin);
        $this->dispatch('toast', type: 'success', message: "La demande de {$demande->user->nomComplet()} est rouverte : elle est de nouveau à traiter.");
    }

    /**
     * Décision confirmée dans une fenêtre SweetAlert2 : approuver ou refuser (avec motif).
     *
     * @param  array<string, mixed>  $valeurs
     */
    public function executer(string $ulid, string $action, array $valeurs = []): void
    {
        $this->demander($ulid, $action);
        $this->motif = is_string($valeurs['motif'] ?? null) ? mb_substr(trim($valeurs['motif']), 0, 255) : '';
        try {
            app()->call($this->confirmer(...));
        } catch (ValidationException $e) {
            $this->dispatch('toast', type: 'error', message: (string) collect($e->errors())->flatten()->first());
            $this->annuler();
        }
    }

    /** @param array<string, mixed> $valeurs */
    public function reautoriserConfirmee(string $ulid, array $valeurs = []): void
    {
        $this->reautoriser($ulid, app(ReautoriserDemandeInscription::class));
    }

    public function annuler(): void
    {
        $this->reset('cible', 'action', 'motif');
        $this->resetValidation();
    }

    public function confirmer(TraiterDemandeInscription $traiter): void
    {
        if ($this->cible === null) {
            return;
        }
        $demande = $this->trouver($this->cible);
        $this->authorize('traiter', $demande);
        $admin = auth()->user();
        abort_if($admin === null, 401);
        $nom = $demande->user->nomComplet();

        try {
            if ($this->action === 'refuser') {
                $this->validate(['motif' => ['required', 'string', 'min:5', 'max:255']], [], ['motif' => 'motif du refus']);
                $traiter->refuser($demande, $admin, $this->motif);
                $this->dispatch('toast', type: 'success', message: "Demande de {$nom} refusée. Elle en a été informée par e-mail.");
            } else {
                $traiter->approuver($demande, $admin);
                $this->dispatch('toast', type: 'success', message: "{$nom} peut maintenant se connecter. Elle en a été informée par e-mail.");
            }
        } catch (DemandeDejaTraitee $e) {
            $this->dispatch('toast', type: 'info', message: $e->getMessage());
        } catch (AdresseNonVerifiee $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
        }

        $this->annuler();
    }

    public function render(): View
    {
        $requete = DemandeAcces::query()->with(['user', 'decideur'])->latest('created_at');
        match ($this->filtre) {
            'en_attente' => $requete->where('decision', DecisionDemande::EnAttente->value),
            'traitees' => $requete->where('decision', '!=', DecisionDemande::EnAttente->value)->reorder()->latest('decide_le'),
            default => null,
        };

        $depuis = now()->subDays(30);
        $compteurs = DemandeAcces::query()->toBase()
            ->selectRaw('sum(case when decision = ? then 1 else 0 end) as en_attente', [DecisionDemande::EnAttente->value])
            ->selectRaw('sum(case when decision = ? and decide_le >= ? then 1 else 0 end) as approuvees', [DecisionDemande::Approuvee->value, $depuis])
            ->selectRaw('sum(case when decision = ? and decide_le >= ? then 1 else 0 end) as refusees', [DecisionDemande::Refusee->value, $depuis])
            ->first();

        return view('livewire.admin.demandes.index', [
            'demandes' => $requete->paginate(15),
            'compteurs' => [
                'en_attente' => (int) ($compteurs->en_attente ?? 0),
                'approuvees' => (int) ($compteurs->approuvees ?? 0),
                'refusees' => (int) ($compteurs->refusees ?? 0),
            ],
            'cibleDemande' => $this->cible !== null ? $this->trouver($this->cible) : null,
        ])->layout('layouts.app', ['breadcrumb' => [
            ['label' => 'Tableau de bord', 'url' => route('tableau-de-bord')],
            ['label' => 'Administration', 'url' => route('admin.tableau-de-bord')],
            ['label' => 'Demandes d\'inscription'],
        ]]);
    }

    private function trouver(string $ulid): DemandeAcces
    {
        return DemandeAcces::query()->with('user')->whereRelation('user', 'ulid', $ulid)->firstOrFail();
    }

    private function normaliserFiltre(): void
    {
        if (! in_array($this->filtre, self::FILTRES, true)) {
            $this->filtre = 'en_attente';
        }
    }
}
