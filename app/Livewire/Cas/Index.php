<?php

declare(strict_types=1);

namespace App\Livewire\Cas;

use App\Actions\Cas\AttribuerCas;
use App\Actions\Cas\SupprimerCas;
use App\Domain\Enums\StatutCas;
use App\Domain\Enums\StatutUtilisateur;
use App\Domain\Exceptions\ActionCasRefusee;
use App\Livewire\Concerns\AvecExportListe;
use App\Livewire\Concerns\AvecTableauServeur;
use App\Models\Cas;
use App\Models\CategorieCas;
use App\Models\TypeService;
use App\Models\TypeViolence;
use App\Models\User;
use App\Services\Exports\SourceExport;
use App\Services\Exports\SourceListeCas;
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
    use AuthorizesRequests, AvecExportListe, AvecTableauServeur;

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

    /** Filtre « consentement » : vide, ou `sans` = cas enregistrés sans consentement actif (D-46). */
    #[Url(as: 'consentement', except: '')]
    public string $consentement = '';

    /**
     * Cas cochés pour l'attribution groupée (administrateur) : relus sous le périmètre à l'exécution.
     *
     * @var list<string>
     */
    public array $selection = [];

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
        if (in_array($propriete, ['categorie', 'violence', 'service', 'referent', 'du', 'au', 'sansSuivi', 'consentement'], true)) {
            $this->normaliser();
            $this->resetPage();
        }
    }

    public function reinitialiser(): void
    {
        $this->reset('recherche', 'categorie', 'violence', 'service', 'referent', 'du', 'au', 'sansSuivi', 'consentement');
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

    /**
     * Attribution groupée (administrateur), confirmée dans une fenêtre SweetAlert2 : tout ou rien, motif obligatoire.
     *
     * @param  array<string, mixed>  $valeurs
     */
    public function attribuerLot(array $valeurs = []): void
    {
        $acteur = $this->acteur();
        abort_unless($acteur->estAdmin(), 403);
        $ulids = array_slice(array_values(array_filter($this->selection, 'is_string')), 0, 50);
        $pair = is_string($valeurs['pair'] ?? null) ? $valeurs['pair'] : '';
        $motif = is_string($valeurs['motif'] ?? null) ? $valeurs['motif'] : '';
        $cible = User::query()->pairs()->where('ulid', $pair)->first();
        $liste = Cas::query()->visiblePar($acteur)->whereIn('ulid', $ulids)->get()->values()->all();
        try {
            if ($cible === null || $liste === [] || count($liste) !== count(array_unique($ulids))) {
                throw ActionCasRefusee::cibleAttributionInvalide();
            }
            app(AttribuerCas::class)->lot($liste, $cible, $motif, $acteur);
        } catch (ActionCasRefusee $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());

            return;
        }
        $this->selection = [];
        $this->dispatch('toast', type: 'success', message: count($liste) > 1 ? count($liste).' cas ont été attribués.' : 'Le cas a été attribué.');
    }

    protected function permissionExport(): string
    {
        return 'cas.exporter';
    }

    protected function sourceExport(User $acteur, bool $sensibles): SourceExport
    {
        return new SourceListeCas($acteur);
    }

    public function render(): View
    {
        $this->normaliser();
        $acteur = $this->acteur();
        /** @var LengthAwarePaginator<int, Cas> $cas */
        $cas = $this->requete($acteur)->paginate(self::PAR_PAGE);

        $limite = now()->subDays(30)->format('Y-m-d H:i:s');
        // Décompte par statut (les huit statuts comptent dans les statistiques) et cas à relancer (statuts non finaux seulement).
        $parStatut = Cas::query()->visiblePar($acteur)->toBase()->selectRaw('statut, count(*) as n')->groupBy('statut')->pluck('n', 'statut');
        $nonFinaux = StatutCas::valeursNonFinales();
        $aRelancer = Cas::query()->visiblePar($acteur)->whereIn('statut', $nonFinaux)
            ->whereRaw('coalesce(derniere_activite_le, ouvert_le) < ?', [$limite])->count();
        $sansConsentement = Cas::query()->visiblePar($acteur)->where('sans_consentement', true)->count();
        $corbeille = $acteur->estAdmin() ? Cas::onlyTrashed()->visiblePar($acteur)->count() : 0;

        $pairs = $acteur->estAdmin()
            ? User::query()->pairs()->whereIn('statut', [StatutUtilisateur::Actif->value, StatutUtilisateur::Suspendu->value])->orderBy('nom')->orderBy('prenom')->limit(300)->get(['id', 'ulid', 'prenom', 'nom', 'statut'])
            : collect();

        return view('livewire.cas.index', [
            'configExport' => $this->configExport($this->acteurExport()), 'peutExporter' => $this->acteurExport()->can('cas.exporter') && $this->acteurExport()->can('exports.exporter'),
            'cas' => $cas, 'zone' => $this->zone, 'estAdmin' => $acteur->estAdmin(), 'corbeille' => $corbeille,
            'parStatut' => $parStatut, 'aRelancer' => $aRelancer, 'sansConsentementTotal' => $sansConsentement,
            'pairsAttribuables' => $pairs->filter(fn (User $p): bool => $p->statut === StatutUtilisateur::Actif)->values(),
            'categories' => CategorieCas::query()->orderBy('ordre')->orderBy('libelle')->get(['id', 'libelle']),
            'violences' => TypeViolence::query()->orderBy('ordre')->orderBy('libelle')->get(['id', 'libelle']),
            'services' => TypeService::query()->orderBy('ordre')->orderBy('libelle')->get(['id', 'libelle']),
            'pairs' => $pairs, 'statuts' => StatutCas::cases(),
            'filtresActifs' => $this->recherche !== '' || $this->categorie !== '' || $this->violence !== '' || $this->service !== '' || $this->referent !== '' || $this->du !== '' || $this->au !== '' || $this->sansSuivi !== '' || $this->consentement !== '',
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
            $requete->whereIn('statut', StatutCas::valeursNonFinales())
                ->whereRaw('coalesce(derniere_activite_le, ouvert_le) < ?', [now()->subDays((int) $this->sansSuivi)->format('Y-m-d H:i:s')]);
        }

        if ($this->consentement === 'sans') {
            $requete->where('sans_consentement', true);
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
        if (! in_array($this->consentement, ['', 'sans'], true)) {
            $this->consentement = '';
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
