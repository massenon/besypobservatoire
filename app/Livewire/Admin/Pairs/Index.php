<?php

declare(strict_types=1);

namespace App\Livewire\Admin\Pairs;

use App\Actions\Pairs\ChangerStatutPair;
use App\Actions\Pairs\ReaffecterDossiersPair;
use App\Domain\Enums\StatutCas;
use App\Domain\Enums\StatutUtilisateur;
use App\Domain\Exceptions\ActionPairRefusee;
use App\Livewire\Concerns\AvecExportListe;
use App\Livewire\Concerns\AvecTableauServeur;
use App\Models\Cas;
use App\Models\User;
use App\Models\Victime;
use App\Services\Exports\SourceExport;
use App\Services\Exports\SourceListePairs;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/** SCR-PAI-01 : liste des pairs (onglets de statut, filtres, tri, actions de masse : suspendre, réaffecter). */
#[Layout('layouts.app')]
#[Title('Pairs éducateurs')]
class Index extends Component
{
    use AuthorizesRequests, AvecExportListe, AvecTableauServeur;

    private const ONGLETS = ['actif', 'en_attente', 'suspendu', 'archive'];

    private const PAR_PAGE = 25;

    #[Url(as: 'statut', except: 'actif')]
    public string $onglet = 'actif';

    #[Url(except: '')]
    public string $ville = '';

    /** '' (tous), 'oui' ou 'non'. */
    #[Url(as: 'double-facteur', except: '')]
    public string $doubleFacteur = '';

    /** @var list<string> ULID cochés. */
    public array $selection = [];

    /** Action de masse en cours de confirmation : suspendre ou reaffecter. */
    #[Locked]
    public string $action = '';

    public string $motif = '';

    public string $cible = '';

    public function mount(): void
    {
        $this->authorize('viewAny', User::class);
        $this->normaliser();
    }

    protected function colonnesTriables(): array
    {
        return ['nom', 'ville', 'last_seen_at', 'victimes_count', 'cas_ouverts_count'];
    }

    public function choisirOnglet(string $onglet): void
    {
        $this->onglet = $onglet;
        $this->selection = [];
        $this->normaliser();
        $this->resetPage();
    }

    public function updatedVille(): void
    {
        $this->resetPage();
    }

    public function updatedDoubleFacteur(): void
    {
        $this->normaliser();
        $this->resetPage();
    }

    public function reinitialiser(): void
    {
        $this->reset('recherche', 'ville', 'doubleFacteur');
        $this->resetPage();
    }

    public function selectionnerPage(): void
    {
        $page = $this->requete()->paginate(self::PAR_PAGE)->getCollection()->pluck('ulid')->all();
        $this->selection = count(array_diff($page, $this->selection)) === 0 ? [] : array_values(array_unique([...$this->selection, ...$page]));
    }

    public function demander(string $action): void
    {
        abort_unless(in_array($action, ['suspendre', 'reaffecter'], true), 422);
        $this->selection = array_values(array_unique(array_filter($this->selection, 'is_string')));
        if ($this->selection === [] || count($this->selection) > 100) {
            return;
        }
        // Chaque compte coché doit être gérable par l'administrateur (action refusée sinon : 403).
        foreach ($this->comptes($this->selection) as $pair) {
            $this->authorize($action === 'suspendre' ? 'suspendre' : 'reaffecter', $pair);
        }
        $this->resetValidation();
        $this->motif = '';
        $this->cible = '';
        $this->action = $action;
    }

    /**
     * Action de masse confirmée dans une fenêtre SweetAlert2 (suspendre ou réaffecter la sélection).
     *
     * @param  array<string, mixed>  $valeurs
     */
    public function executer(string $action, array $valeurs = []): void
    {
        $this->demander($action);
        if ($this->action === '') {
            return;
        }
        $texte = static fn (string $cle): string => is_string($valeurs[$cle] ?? null) ? mb_substr(trim($valeurs[$cle]), 0, 255) : '';
        $this->motif = $texte('motif');
        $this->cible = $texte('cible');
        try {
            app()->call($this->confirmer(...));
        } catch (ValidationException $e) {
            $this->dispatch('toast', type: 'error', message: (string) collect($e->errors())->flatten()->first());
        }
        if ($this->getErrorBag()->isNotEmpty()) {
            $this->dispatch('toast', type: 'error', message: (string) $this->getErrorBag()->first());
        }
        $this->annuler();
    }

    public function annuler(): void
    {
        $this->reset('action', 'motif', 'cible');
        $this->resetValidation();
    }

    public function confirmer(ChangerStatutPair $statut, ReaffecterDossiersPair $reaffecter): void
    {
        $acteur = auth()->user();
        abort_if($acteur === null, 401);
        $comptes = $this->comptes($this->selection);
        $ok = 0;
        $erreurs = [];

        if ($this->action === 'suspendre') {
            $this->validate(['motif' => ['nullable', 'string', 'max:255']], [], ['motif' => 'motif']);
            foreach ($comptes as $pair) {
                $this->authorize('suspendre', $pair);
                try {
                    $statut->suspendre($pair, $acteur, $this->motif);
                    $ok++;
                } catch (ActionPairRefusee $e) {
                    $erreurs[] = $e->getMessage();
                }
            }
            $verbe = $ok > 1 ? 'comptes suspendus' : 'compte suspendu';
        } elseif ($this->action === 'reaffecter') {
            $this->validate(['cible' => ['required', 'string', 'size:26']], ['cible.required' => 'Choisissez le pair qui recevra les dossiers.'], ['cible' => 'pair cible']);
            $cible = User::query()->pairs()->where('ulid', $this->cible)->first();
            if ($cible === null) {
                $this->addError('cible', 'Choisissez le pair qui recevra les dossiers.');

                return;
            }
            $victimes = $cas = 0;
            foreach ($comptes as $pair) {
                $this->authorize('reaffecter', $pair);
                try {
                    $res = $reaffecter->handle($pair, $cible, $acteur);
                    $victimes += $res['victimes'];
                    $cas += $res['cas'];
                    $ok++;
                } catch (ActionPairRefusee $e) {
                    $erreurs[] = $e->getMessage();
                }
            }
            $verbe = "pair(s) traité(s) : {$victimes} personne(s) accompagnée(s) et {$cas} cas transférés";
        } else {
            return;
        }

        if ($erreurs !== []) {
            $this->dispatch('toast', type: 'error', message: implode(' ', array_unique($erreurs)));
        }
        if ($ok > 0) {
            $this->dispatch('toast', type: 'success', message: "{$ok} {$verbe}.");
        }
        $this->selection = [];
        $this->annuler();
    }

    protected function permissionExport(): string
    {
        return 'pairs.exporter';
    }

    protected function sourceExport(User $acteur, bool $sensibles): SourceExport
    {
        return new SourceListePairs;
    }

    public function render(): View
    {
        $this->normaliser();
        /** @var LengthAwarePaginator<int, User> $pairs */
        $pairs = $this->requete()->paginate(self::PAR_PAGE);

        $parStatut = User::query()->pairs()->toBase()->selectRaw('statut, count(*) as n')->groupBy('statut')->pluck('n', 'statut');
        $compteurs = [];
        foreach (self::ONGLETS as $statut) {
            $compteurs[$statut] = (int) ($parStatut[$statut] ?? 0);
        }

        $villes = User::query()->pairs()->whereNotNull('ville')->distinct()->orderBy('ville')->limit(100)->pluck('ville');
        $cibles = $this->selection !== [] ? $this->ciblesPossibles() : collect();
        $apercu = ['victimes' => 0, 'cas' => 0];
        if ($this->selection !== []) {
            $ids = User::query()->pairs()->whereIn('ulid', $this->selection)->pluck('id');
            $apercu = [
                'victimes' => Victime::query()->whereIn('pair_referent_id', $ids)->count(),
                'cas' => Cas::query()->whereIn('pair_responsable_id', $ids)->count(),
            ];
        }

        return view('livewire.admin.pairs.index', [
            'configExport' => $this->configExport($this->acteurExport()), 'peutExporter' => $this->acteurExport()->can('pairs.exporter') && $this->acteurExport()->can('exports.exporter'),
            'pairs' => $pairs,
            'compteurs' => $compteurs,
            'villes' => $villes,
            'cibles' => $cibles,
            'apercu' => $apercu,
            'selectionComptes' => count($this->selection),
            'filtresActifs' => $this->recherche !== '' || $this->ville !== '' || $this->doubleFacteur !== '',
        ])->layout('layouts.app', ['breadcrumb' => [
            ['label' => 'Tableau de bord', 'url' => route('tableau-de-bord')],
            ['label' => 'Administration', 'url' => route('admin.tableau-de-bord')],
            ['label' => 'Pairs éducateurs'],
        ]]);
    }

    /** @return Builder<User> */
    private function requete(): Builder
    {
        $requete = User::query()->pairs()->with('roles')
            ->withCount([
                'victimesReferent as victimes_count',
                'casResponsable as cas_ouverts_count' => fn ($q) => $q->whereIn('statut', StatutCas::valeursNonFinales()),
            ])
            ->where('statut', $this->onglet);

        foreach (preg_split('/\s+/', trim($this->recherche), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $mot) {
            $motif = $this->motifLike($mot);
            $requete->where(fn ($w) => $w->where('prenom', 'like', $motif)->orWhere('nom', 'like', $motif)->orWhere('email', 'like', $motif)->orWhere('telephone', 'like', $motif));
        }
        if ($this->ville !== '') {
            $requete->where('ville', $this->ville);
        }
        if ($this->doubleFacteur === 'oui') {
            $requete->whereNotNull('two_factor_confirmed_at');
        } elseif ($this->doubleFacteur === 'non') {
            $requete->whereNull('two_factor_confirmed_at');
        }

        $sens = $this->sens === 'desc' ? 'desc' : 'asc';
        match ($this->tri) {
            'nom' => $requete->orderBy('nom', $sens)->orderBy('prenom', $sens),
            'last_seen_at' => $requete->orderByRaw('last_seen_at is null')->orderBy('last_seen_at', $sens),
            default => $requete->orderBy($this->tri, $sens),
        };

        return $requete->orderBy('id');
    }

    /**
     * @param  list<string>  $ulids
     * @return \Illuminate\Database\Eloquent\Collection<int, User>
     */
    private function comptes(array $ulids): Collection
    {
        return User::query()->pairs()->with('roles')->whereIn('ulid', $ulids)->get();
    }

    /** @return Collection<int, User> */
    private function ciblesPossibles(): Collection
    {
        return User::query()->pairs()->where('statut', StatutUtilisateur::Actif->value)->whereNotIn('ulid', $this->selection)
            ->orderBy('nom')->orderBy('prenom')->limit(300)->get(['id', 'ulid', 'prenom', 'nom', 'ville']);
    }

    private function normaliser(): void
    {
        if (! in_array($this->onglet, self::ONGLETS, true)) {
            $this->onglet = 'actif';
        }
        if (! in_array($this->doubleFacteur, ['', 'oui', 'non'], true)) {
            $this->doubleFacteur = '';
        }
        $this->ville = mb_substr($this->ville, 0, 100);
        $this->normaliserTri();
    }
}
