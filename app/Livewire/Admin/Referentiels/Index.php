<?php

declare(strict_types=1);

namespace App\Livewire\Admin\Referentiels;

use App\Domain\Exceptions\ReferentielUtilise;
use App\Models\CategorieCas;
use App\Models\MotifSansConsentement;
use App\Models\Referentiel;
use App\Models\TypeService;
use App\Models\TypeViolence;
use App\Services\Journal\Journal;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * SCR-REF-01 et 02 : catégories de cas, types de violence, types de service (EX-REF-01..04, RG-010, RG-011).
 * Libellé unique sans tenir compte de la casse, slug stable, désactivation plutôt que suppression, suppression refusée si l'élément est utilisé.
 */
#[Layout('layouts.app')]
#[Title('Référentiels')]
class Index extends Component
{
    use AuthorizesRequests, WithPagination;

    /** @var array<string, array{0: class-string<Referentiel>, 1: string, 2: string, 3: string}> */
    private const TYPES = [
        'categories' => [CategorieCas::class, 'Catégories de cas', 'catégorie', 'une'],
        'violences' => [TypeViolence::class, 'Types de violence', 'type de violence', 'un'],
        'services' => [TypeService::class, 'Types de service', 'type de service', 'un'],
        'motifs' => [MotifSansConsentement::class, 'Motifs sans consentement', 'motif sans consentement', 'un'],
    ];

    private const PAR_PAGE = 25;

    #[Url(as: 'liste', except: 'categories')]
    public string $type = 'categories';

    #[Url(as: 'q', except: '')]
    public string $recherche = '';

    #[Url(as: 'statut', except: '')]
    public string $statut = '';

    #[Locked]
    public bool $formulaire = false;

    #[Locked]
    public ?int $editeId = null;

    public string $libelle = '';

    public string $description = '';

    public string $couleur = '';

    public bool $actif = true;

    public function mount(): void
    {
        abort_unless(auth()->user()?->estAdmin() === true, 403);
        $this->authorize('viewAny', $this->classe());
        $this->normaliser();
    }

    public function choisirType(string $type): void
    {
        $this->type = $type;
        $this->normaliser();
        $this->fermer();
        $this->resetPage();
    }

    public function updatedRecherche(): void
    {
        $this->recherche = mb_substr(trim($this->recherche), 0, 100);
        $this->resetPage();
    }

    public function updatedStatut(): void
    {
        $this->normaliser();
        $this->resetPage();
    }

    public function reinitialiser(): void
    {
        $this->reset('recherche', 'statut');
        $this->resetPage();
    }

    public function creer(): void
    {
        $this->authorize('create', $this->classe());
        $this->reset('editeId', 'libelle', 'description', 'couleur');
        $this->actif = true;
        $this->resetValidation();
        $this->formulaire = true;
    }

    public function modifier(int $id): void
    {
        $element = $this->trouver($id);
        $this->authorize('update', $element);
        $this->editeId = $element->id;
        $this->libelle = $element->libelle;
        $this->description = (string) $element->description;
        $this->couleur = (string) $element->couleur;
        $this->actif = $element->actif;
        $this->resetValidation();
        $this->formulaire = true;
    }

    public function fermer(): void
    {
        $this->formulaire = false;
        $this->reset('editeId', 'libelle', 'description', 'couleur');
        $this->resetValidation();
    }

    public function enregistrer(): void
    {
        $existant = $this->editeId !== null ? $this->trouver($this->editeId) : null;
        $existant !== null ? $this->authorize('update', $existant) : $this->authorize('create', $this->classe());

        $this->libelle = trim((string) preg_replace('/\s+/u', ' ', $this->libelle));
        $this->validate([
            'libelle' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:500'],
            'couleur' => ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'actif' => ['boolean'],
        ], ['libelle.required' => 'Le libellé est obligatoire.', 'couleur.regex' => 'Saisissez une couleur au format #RRGGBB.'], ['libelle' => 'libellé']);

        $minuscule = mb_strtolower($this->libelle);
        $doublon = $this->requete(false)->when($existant !== null, fn (Builder $q) => $q->whereKeyNot($existant?->getKey()))
            ->pluck('libelle')->contains(fn ($l) => mb_strtolower((string) $l) === $minuscule);
        if ($doublon) {
            $this->addError('libelle', 'Ce libellé existe déjà.');

            return;
        }

        $classe = $this->classe();
        if ($existant === null) {
            $element = new $classe;
            $element->fill(['libelle' => $this->libelle, 'description' => $this->description ?: null, 'couleur' => $this->couleur ?: null, 'actif' => $this->actif, 'ordre' => (int) $classe::query()->max('ordre') + 1]);
            $element->slug = $this->slugUnique($this->libelle);
            $element->save();
            $evenement = 'referentiel.cree';
        } else {
            $element = $existant;
            $actifAvant = $element->actif;
            $element->fill(['libelle' => $this->libelle, 'description' => $this->description ?: null, 'couleur' => $this->couleur ?: null, 'actif' => $this->actif]);
            $element->save();
            $evenement = $actifAvant !== $element->actif ? ($element->actif ? 'referentiel.active' : 'referentiel.desactive') : 'referentiel.modifie';
        }
        Journal::gestion('referentiels', $evenement, auth()->user(), $element, ['liste' => $this->type]);
        $this->dispatch('toast', type: 'success', message: $existant === null ? 'Élément créé.' : 'Modifications enregistrées.');
        $this->fermer();
    }

    /**
     * Activation ou désactivation, confirmée dans une fenêtre SweetAlert2.
     *
     * @param  array<string, mixed>  $valeurs
     */
    public function basculer(int $id, array $valeurs = []): void
    {
        $element = $this->trouver($id);
        $this->authorize('update', $element);
        $element->actif = ! $element->actif;
        $element->save();
        Journal::gestion('referentiels', $element->actif ? 'referentiel.active' : 'referentiel.desactive', auth()->user(), $element, ['liste' => $this->type]);
        $this->dispatch('toast', type: 'success', message: $element->actif ? 'Élément activé.' : 'Élément désactivé : il n\'apparaît plus dans les formulaires.');
    }

    /** @param array<string, mixed> $valeurs */
    public function supprimer(int $id, array $valeurs = []): void
    {
        $element = $this->trouver($id);
        abort_unless(auth()->user()?->can('referentiels.supprimer') === true, 403);
        try {
            $element->getConnection()->transaction(function () use ($element): void {
                if ($element->estUtilise()) {
                    throw new ReferentielUtilise;
                }
                $element->delete();
            });
        } catch (ReferentielUtilise $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());

            return;
        }
        Journal::gestion('referentiels', 'referentiel.supprime', auth()->user(), null, ['liste' => $this->type, 'element_id' => $id]);
        $this->dispatch('toast', type: 'success', message: 'Élément supprimé.');
    }

    /** Réordonnancement accessible : boutons Monter / Descendre (RG-010). */
    public function deplacer(int $id, string $sens): void
    {
        $element = $this->trouver($id);
        $this->authorize('update', $element);
        if (! in_array($sens, ['haut', 'bas'], true)) {
            return;
        }
        $classe = $this->classe();
        $element->getConnection()->transaction(function () use ($classe, $element, $sens): void {
            $ids = $classe::query()->orderBy('ordre')->orderBy('libelle')->lockForUpdate()->pluck('id')->all();
            $position = array_search($element->id, $ids, true);
            if (! is_int($position)) {
                return;
            }
            $voisin = $sens === 'haut' ? $position - 1 : $position + 1;
            if (! isset($ids[$voisin])) {
                return;
            }
            [$ids[$position], $ids[$voisin]] = [$ids[$voisin], $ids[$position]];
            foreach ($ids as $rang => $identifiant) {
                $classe::query()->whereKey($identifiant)->update(['ordre' => $rang + 1]);
            }
        });
        Journal::gestion('referentiels', 'referentiel.reordonne', auth()->user(), $element, ['liste' => $this->type, 'sens' => $sens]);
    }

    public function render(): View
    {
        $this->normaliser();
        $classe = $this->classe();
        $requete = $this->requete(true)->withCount(['cas' => fn ($q) => $q->withTrashed()]);
        foreach (preg_split('/\s+/', trim($this->recherche), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $mot) {
            $motif = '%'.addcslashes($mot, '%_\\').'%';
            $requete->where(fn ($w) => $w->where('libelle', 'like', $motif)->orWhere('description', 'like', $motif));
        }
        if ($this->statut === 'actif') {
            $requete->where('actif', true);
        } elseif ($this->statut === 'inactif') {
            $requete->where('actif', false);
        }

        $total = $classe::query()->count();

        return view('livewire.admin.referentiels.index', [
            'elements' => $requete->paginate(self::PAR_PAGE),
            'types' => array_map(fn (array $t): string => $t[1], self::TYPES),
            'nomType' => self::TYPES[$this->type][1],
            'singulier' => self::TYPES[$this->type][2],
            'article' => self::TYPES[$this->type][3],
            'total' => $total,
            'filtresActifs' => $this->recherche !== '' || $this->statut !== '',
            'peutModifier' => auth()->user()?->can('create', $classe) ?? false,
            'edition' => $this->editeId !== null,
        ])->layout('layouts.app', ['title' => 'Référentiels', 'breadcrumb' => [
            ['label' => 'Tableau de bord', 'url' => route('tableau-de-bord')],
            ['label' => 'Administration', 'url' => route('admin.tableau-de-bord')],
            ['label' => 'Référentiels'],
        ]]);
    }

    /** @return Builder<Referentiel> */
    private function requete(bool $trie): Builder
    {
        $classe = $this->classe();
        $requete = $classe::query();

        return $trie ? $requete->orderBy('ordre')->orderBy('libelle') : $requete;
    }

    /** @return class-string<Referentiel> */
    private function classe(): string
    {
        return self::TYPES[$this->type][0] ?? self::TYPES['categories'][0];
    }

    private function trouver(int $id): Referentiel
    {
        return $this->classe()::query()->findOrFail($id);
    }

    private function slugUnique(string $libelle): string
    {
        $base = Str::slug($libelle) ?: 'element';
        $slug = $base;
        $i = 2;
        while ($this->classe()::query()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$i++;
        }

        return $slug;
    }

    private function normaliser(): void
    {
        if (! isset(self::TYPES[$this->type])) {
            $this->type = 'categories';
        }
        if (! in_array($this->statut, ['', 'actif', 'inactif'], true)) {
            $this->statut = '';
        }
    }
}
