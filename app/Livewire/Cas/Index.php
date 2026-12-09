<?php

declare(strict_types=1);

namespace App\Livewire\Cas;

use App\Actions\Cas\SupprimerCas;
use App\Domain\Enums\StatutCas;
use App\Domain\Enums\StatutUtilisateur;
use App\Domain\Exceptions\ActionCasRefusee;
use App\Livewire\Concerns\AvecTableauServeur;
use App\Models\Cas;
use App\Models\CategorieCas;
use App\Models\TypeService;
use App\Models\TypeViolence;
use App\Models\User;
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
 * SCR-CAS-01 : liste des cas. Un pair ne voit que ses cas, un administrateur tous (+ corbeille) ; un dossier de mineur
 * n'apparaît qu'aux utilisateurs habilités. Aucune donnée chiffrée n'est affichée, triée ni cherchée : numéro, code de victime, listes.
 */
#[Layout('layouts.app')]
#[Title('Cas')]
class Index extends Component
{
    use AuthorizesRequests, AvecTableauServeur;

    private const PAR_PAGE = 25;

    public const SANS_SUIVI = ['7', '15', '30', '60'];

    #[Locked]
    public string $zone = 'pair';

    /** Onglet : tous (vide), un statut, ou la corbeille (administrateur). */
    #[Url(as: 'statut', except: '')]
    public string $statut = '';

    #[Url(as: 'categorie', except: '')]
    public string $categorie = '';

    #[Url(as: 'violence', except: '')]
    public string $violence = '';

    #[Url(as: 'service', except: '')]
    public string $service = '';

    #[Url(as: 'pair', except: '')]
    public string $referent = '';

    #[Url(as: 'du', except: '')]
    public string $du = '';

    #[Url(as: 'au', except: '')]
    public string $au = '';

    #[Url(as: 'sans_suivi', except: '')]
    public string $sansSuivi = '';

    public function mount(): void
    {
        $this->zone = $this->acteur()->estAdmin() ? 'admin' : 'pair';
        $this->authorize('viewAny', Cas::class);
        $this->normaliser();
    }

    protected function colonnesTriables(): array
    {
        return ['derniere_activite_le', 'numero', 'date_faits', 'ouvert_le'];
    }

    public function choisirOnglet(string $statut): void
    {
        $this->statut = $statut;
        $this->normaliser();
        $this->resetPage();
    }

    public function updated(string $propriete): void
    {
        if (in_array($propriete, ['categorie', 'violence', 'service', 'referent', 'du', 'au', 'sansSuivi'], true)) {
            $this->normaliser();
            $this->resetPage();
        }
    }

    public function reinitialiser(): void
    {
        $this->reset('recherche', 'categorie', 'violence', 'service', 'referent', 'du', 'au', 'sansSuivi');
        $this->resetPage();
    }

    /**
     * Restauration depuis la corbeille (administrateur).
     *
     * @param  array<string, mixed>  $valeurs
     */
    public function restaurer(string $ulid, array $valeurs = []): void
    {
        $acteur = $this->acteur();
        $cas = Cas::onlyTrashed()->visiblePar($acteur)->where('ulid', $ulid)->firstOrFail();
        $this->authorize('restore', $cas);
        try {
            app(SupprimerCas::class)->restaurer($cas, $acteur);
            $this->dispatch('toast', type: 'success', message: 'Cas restauré.');
        } catch (ActionCasRefusee $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
        }
    }

    public function render(): View
    {
        $this->normaliser();
        $acteur = $this->acteur();
        /** @var LengthAwarePaginator<int, Cas> $cas */
        $cas = $this->requete($acteur)->paginate(self::PAR_PAGE);

        $limite = now()->subDays(30)->format('Y-m-d H:i:s');
        $kpi = Cas::query()->visiblePar($acteur)->toBase()
            ->selectRaw("count(*) as total, sum(case when statut = 'ouvert' then 1 else 0 end) as ouverts, sum(case when statut = 'en_cours' then 1 else 0 end) as en_cours, sum(case when statut = 'transmis' then 1 else 0 end) as transmis, sum(case when statut <> 'clos' and coalesce(derniere_activite_le, ouvert_le) < ? then 1 else 0 end) as a_relancer", [$limite])
            ->first();
        $corbeille = $acteur->estAdmin() ? Cas::onlyTrashed()->visiblePar($acteur)->count() : 0;

        $pairs = $acteur->estAdmin()
            ? User::query()->pairs()->whereIn('statut', [StatutUtilisateur::Actif->value, StatutUtilisateur::Suspendu->value])->orderBy('nom')->orderBy('prenom')->limit(300)->get(['id', 'ulid', 'prenom', 'nom'])
            : collect();

        return view('livewire.cas.index', [
            'cas' => $cas, 'zone' => $this->zone, 'estAdmin' => $acteur->estAdmin(), 'corbeille' => $corbeille,
            'kpi' => ['total' => (int) ($kpi->total ?? 0), 'ouverts' => (int) ($kpi->ouverts ?? 0), 'en_cours' => (int) ($kpi->en_cours ?? 0), 'transmis' => (int) ($kpi->transmis ?? 0), 'a_relancer' => (int) ($kpi->a_relancer ?? 0)],
            'categories' => CategorieCas::query()->orderBy('ordre')->orderBy('libelle')->get(['id', 'libelle']),
            'violences' => TypeViolence::query()->orderBy('ordre')->orderBy('libelle')->get(['id', 'libelle']),
            'services' => TypeService::query()->orderBy('ordre')->orderBy('libelle')->get(['id', 'libelle']),
            'pairs' => $pairs, 'statuts' => StatutCas::cases(),
            'filtresActifs' => $this->recherche !== '' || $this->categorie !== '' || $this->violence !== '' || $this->service !== '' || $this->referent !== '' || $this->du !== '' || $this->au !== '' || $this->sansSuivi !== '',
            'peutCreer' => $acteur->can('create', Cas::class),
        ])->layout('layouts.app', ['title' => 'Cas', 'breadcrumb' => [
            ['label' => 'Tableau de bord', 'url' => route('tableau-de-bord')],
            ['label' => $this->zone === 'admin' ? 'Cas' : 'Mes cas'],
        ]]);
    }

    /** @return Builder<Cas> */
    private function requete(User $acteur): Builder
    {
        $requete = Cas::query()->visiblePar($acteur)
            ->with(['victime:id,code,tranche_age', 'categorie:id,libelle', 'typeViolence:id,libelle', 'typesService:id,libelle', 'pairResponsable:id,prenom,nom']);

        if ($this->statut === 'corbeille' && $acteur->estAdmin()) {
            $requete->onlyTrashed();
        } elseif (StatutCas::tryFrom($this->statut) !== null) {
            $requete->where('statut', $this->statut);
        }
        if ($this->recherche !== '') {
            $motif = $this->motifLike($this->recherche);
            $requete->where(fn (Builder $q) => $q->where('numero', 'like', $motif)->orWhereHas('victime', fn (Builder $v) => $v->where('code', 'like', $motif)));
        }
        if ($this->categorie !== '') {
            $requete->where('categorie_id', (int) $this->categorie);
        }
        if ($this->violence !== '') {
            $requete->where('type_violence_id', (int) $this->violence);
        }
        if ($this->service !== '') {
            $requete->whereHas('typesService', fn (Builder $q) => $q->where('types_service.id', (int) $this->service));
        }
        if ($this->referent !== '' && $acteur->estAdmin()) {
            $requete->whereHas('pairResponsable', fn (Builder $q) => $q->where('ulid', $this->referent));
        }
        if ($this->du !== '') {
            $requete->whereDate('date_faits', '>=', $this->du);
        }
        if ($this->au !== '') {
            $requete->whereDate('date_faits', '<=', $this->au);
        }
        if ($this->sansSuivi !== '') {
            $requete->where('statut', '<>', StatutCas::Clos->value)
                ->whereRaw('coalesce(derniere_activite_le, ouvert_le) < ?', [now()->subDays((int) $this->sansSuivi)->format('Y-m-d H:i:s')]);
        }

        $sens = $this->sens === 'asc' ? 'asc' : 'desc';
        $requete->orderBy($this->tri, $sens);

        return $requete->orderByDesc('id');
    }

    private function normaliser(): void
    {
        $acteur = $this->acteur();
        $valides = ['', ...array_map(fn (StatutCas $s) => $s->value, StatutCas::cases())];
        if ($acteur->estAdmin()) {
            $valides[] = 'corbeille';
        }
        if (! in_array($this->statut, $valides, true)) {
            $this->statut = '';
        }
        foreach (['categorie', 'violence', 'service'] as $champ) {
            $this->{$champ} = ctype_digit($this->{$champ}) ? $this->{$champ} : '';
        }
        $this->referent = mb_substr($this->referent, 0, 26);
        foreach (['du', 'au'] as $champ) {
            $date = $this->{$champ} === '' ? false : \DateTimeImmutable::createFromFormat('!Y-m-d', $this->{$champ});
            if ($this->{$champ} !== '' && (! $date || $date->format('Y-m-d') !== $this->{$champ})) {
                $this->{$champ} = '';
            }
        }
        if (! in_array($this->sansSuivi, ['', ...self::SANS_SUIVI], true)) {
            $this->sansSuivi = '';
        }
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
