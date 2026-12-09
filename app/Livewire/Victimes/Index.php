<?php

declare(strict_types=1);

namespace App\Livewire\Victimes;

use App\Actions\Victimes\SupprimerVictime;
use App\Domain\Enums\StatutUtilisateur;
use App\Domain\Exceptions\ActionVictimeRefusee;
use App\Livewire\Concerns\AvecExportListe;
use App\Livewire\Concerns\AvecTableauServeur;
use App\Models\User;
use App\Models\Victime;
use App\Services\Exports\SourceExport;
use App\Services\Exports\SourceListeVictimes;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * SCR-VIC-01 : liste des victimes. Un pair ne voit que ses victimes, un administrateur toutes (+ corbeille) ; les mineurs
 * n'apparaissent qu'aux utilisateurs habilités et seulement par initiales. Recherche : code, ville ou nom exact (empreinte).
 */
#[Layout('layouts.app')]
#[Title('Personnes accompagnées')]
class Index extends Component
{
    use AuthorizesRequests, AvecExportListe, AvecTableauServeur;

    private const PAR_PAGE = 25;

    #[Locked]
    public string $zone = 'pair';

    #[Url(as: 'pair', except: '')]
    public string $referent = '';

    #[Url(as: 'consentement', except: '')]
    public string $consentement = '';

    #[Url(as: 'vue', except: 'actives')]
    public string $vue = 'actives';

    public function mount(): void
    {
        $this->zone = $this->acteur()->estAdmin() ? 'admin' : 'pair';
        $this->authorize('viewAny', Victime::class);
        $this->normaliser();
    }

    protected function colonnesTriables(): array
    {
        return ['created_at', 'code', 'ville', 'cas_count', 'dernier_suivi_le'];
    }

    public function updatedReferent(): void
    {
        $this->resetPage();
    }

    public function updatedConsentement(): void
    {
        $this->normaliser();
        $this->resetPage();
    }

    public function choisirVue(string $vue): void
    {
        $this->vue = $vue;
        $this->normaliser();
        $this->resetPage();
    }

    public function reinitialiser(): void
    {
        $this->reset('recherche', 'referent', 'consentement');
        $this->resetPage();
    }

    /** Restauration depuis la corbeille (administrateur). */
    /** @param array<string, mixed> $valeurs */
    public function restaurer(string $ulid, array $valeurs = []): void
    {
        $action = app(SupprimerVictime::class);
        $acteur = $this->acteur();
        $victime = Victime::onlyTrashed()->visiblePar($acteur)->where('ulid', $ulid)->firstOrFail();
        $this->authorize('restore', $victime);
        try {
            $action->restaurer($victime, $acteur);
            $this->dispatch('toast', type: 'success', message: 'Fiche restaurée.');
        } catch (ActionVictimeRefusee $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
        }
    }

    protected function permissionExport(): string
    {
        return 'victimes.exporter';
    }

    protected function sourceExport(User $acteur, bool $sensibles): SourceExport
    {
        return new SourceListeVictimes($acteur, $sensibles);
    }

    public function render(): View
    {
        $this->normaliser();
        $acteur = $this->acteur();
        /** @var LengthAwarePaginator<int, Victime> $victimes */
        $victimes = $this->requete($acteur)->paginate(self::PAR_PAGE);

        $base = Victime::query()->visiblePar($acteur)->toBase();
        $kpi = (clone $base)->selectRaw('count(*) as total, sum(case when consentement_actif then 1 else 0 end) as avec_consentement')->first();
        $total = (int) ($kpi->total ?? 0);
        $avec = (int) ($kpi->avec_consentement ?? 0);
        $corbeille = $acteur->estAdmin() ? Victime::onlyTrashed()->visiblePar($acteur)->count() : 0;

        $pairs = $acteur->estAdmin()
            ? User::query()->pairs()->whereIn('statut', [StatutUtilisateur::Actif->value, StatutUtilisateur::Suspendu->value])->orderBy('nom')->orderBy('prenom')->limit(300)->get(['id', 'ulid', 'prenom', 'nom'])
            : collect();

        return view('livewire.victimes.index', [
            'configExport' => $this->configExport($this->acteurExport()), 'peutExporter' => $this->acteurExport()->can('victimes.exporter') && $this->acteurExport()->can('exports.exporter'),
            'victimes' => $victimes, 'total' => $total, 'avecConsentement' => $avec, 'sansConsentement' => $total - $avec, 'corbeille' => $corbeille,
            'pairs' => $pairs, 'estAdmin' => $acteur->estAdmin(),
            'filtresActifs' => $this->recherche !== '' || $this->referent !== '' || $this->consentement !== '',
            'peutCreer' => $acteur->can('create', Victime::class),
        ])->layout('layouts.app', ['title' => $this->zone === 'admin' ? 'Victimes' : 'Mes victimes', 'breadcrumb' => [
            ['label' => 'Tableau de bord', 'url' => route('tableau-de-bord')],
            ['label' => $this->zone === 'admin' ? 'Victimes' : 'Mes victimes'],
        ]]);
    }

    /** @return Builder<Victime> */
    private function requete(User $acteur): Builder
    {
        $requete = Victime::query()->visiblePar($acteur)
            ->with('pairReferent:id,prenom,nom')
            ->withCount('cas')
            ->withMax('cas as dernier_suivi_le', 'derniere_activite_le');

        if ($this->vue === 'corbeille' && $acteur->estAdmin()) {
            $requete->onlyTrashed();
        }
        $requete->rechercher($this->recherche);
        if ($this->referent !== '' && $acteur->estAdmin()) {
            $requete->whereHas('pairReferent', fn ($q) => $q->where('ulid', $this->referent));
        }
        if ($this->consentement === 'oui') {
            $requete->where('consentement_actif', true);
        } elseif ($this->consentement === 'non') {
            $requete->where('consentement_actif', false);
        }

        $sens = $this->sens === 'asc' ? 'asc' : 'desc';
        $requete->orderBy($this->tri, $sens);

        return $requete->orderByDesc('id');
    }

    private function normaliser(): void
    {
        if (! in_array($this->vue, ['actives', 'corbeille'], true) || ($this->vue === 'corbeille' && ! $this->acteur()->estAdmin())) {
            $this->vue = 'actives';
        }
        if (! in_array($this->consentement, ['', 'oui', 'non'], true)) {
            $this->consentement = '';
        }
        $this->referent = mb_substr($this->referent, 0, 26);
        $valide = in_array($this->tri, $this->colonnesTriables(), true);
        $this->normaliserTri();
        if (! $valide) {
            $this->sens = 'desc';
        }
    }

    private function acteur(): User
    {
        $acteur = auth()->user();
        abort_if($acteur === null, 401);

        return $acteur;
    }
}
