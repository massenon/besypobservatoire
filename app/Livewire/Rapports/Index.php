<?php

declare(strict_types=1);

namespace App\Livewire\Rapports;

use App\Actions\Rapports\CreerExport;
use App\Domain\Enums\FormatExport;
use App\Domain\Enums\StatutUtilisateur;
use App\Domain\Enums\TypeRapport;
use App\Domain\Exceptions\ExportRefuse;
use App\Models\CategorieCas;
use App\Models\TypeViolence;
use App\Models\User;
use App\Services\Exports\SourceRapport;
use App\Services\Rapports\FiltresRapport;
use App\Services\Rapports\ServiceRapports;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\URL as Adresses;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * SCR-RAP-01 : les six rapports du legacy en onglets, avec année, filtres et période. Un pair ne voit que ses cas (RG-033) ;
 * un non-administrateur voit les effectifs inférieurs au seuil masqués. SCR-RAP-02 : export XLSX / CSV / PDF côté serveur, après
 * confirmation du mot de passe (SweetAlert2), téléchargé par URL signée à usage unique, journalisé.
 */
#[Layout('layouts.app')]
#[Title('Rapports')]
class Index extends Component
{
    #[Locked]
    public string $zone = 'pair';

    #[Url(as: 'onglet', except: 'general')]
    public string $onglet = 'general';

    #[Url(as: 'annee', except: '')]
    public string $annee = '';

    #[Url(as: 'mois', except: '')]
    public string $mois = '';

    #[Url(as: 'du', except: '')]
    public string $du = '';

    #[Url(as: 'au', except: '')]
    public string $au = '';

    #[Url(as: 'pair', except: '')]
    public string $pair = '';

    #[Url(as: 'categorie', except: '')]
    public string $categorie = '';

    #[Url(as: 'violence', except: '')]
    public string $violence = '';

    public function mount(): void
    {
        $acteur = $this->acteur();
        abort_unless($acteur->can('rapports.voir'), 403);
        $this->zone = $acteur->estAdmin() ? 'admin' : 'pair';
        if (request()->query('annee') === null) {
            $this->annee = (string) now()->year; // par défaut : l'année en cours ; « toutes » est un choix explicite
        }
        $this->normaliser();
    }

    public function choisirOnglet(string $onglet): void
    {
        $this->onglet = $onglet;
        $this->normaliser();
    }

    public function updated(string $propriete): void
    {
        $this->normaliser();
    }

    public function reinitialiser(): void
    {
        $this->reset('mois', 'du', 'au', 'pair', 'categorie', 'violence');
        $this->annee = (string) now()->year;
    }

    /**
     * Export du rapport affiché. Appelé après la confirmation SweetAlert2 (format + mot de passe) ; tout est revérifié ici :
     * permission, format, mot de passe, limite de débit. Le navigateur reçoit une URL signée valable cinq minutes.
     *
     * @param  array<string, mixed>  $valeurs
     */
    public function exporter(array $valeurs = []): void
    {
        $acteur = $this->acteur();
        abort_unless($acteur->can('rapports.exporter') && $acteur->can('exports.exporter'), 403);
        $this->normaliser();
        $format = FormatExport::tryFrom(is_string($valeurs['format'] ?? null) ? $valeurs['format'] : '');
        $mdp = is_string($valeurs['motDePasse'] ?? null) ? $valeurs['motDePasse'] : '';
        if ($format === null || $mdp === '') {
            $this->dispatch('toast', type: 'error', message: 'Choisissez un format et saisissez votre mot de passe.');

            return;
        }
        $type = TypeRapport::from($this->onglet);
        $filtres = $this->filtres();
        $source = new SourceRapport($type, app(ServiceRapports::class)->calculer($type, $acteur, $filtres), $filtres);
        try {
            $export = app(CreerExport::class)->handle($acteur, $source, $format, $mdp);
        } catch (ExportRefuse $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());

            return;
        }
        $this->dispatch('telecharger', url: Adresses::temporarySignedRoute('exports.telecharger', now()->addMinutes(5), ['ulid' => $export->ulid]));
        $this->dispatch('toast', type: 'success', message: 'Export prêt : le téléchargement démarre.');
    }

    public function render(): View
    {
        $this->normaliser();
        $acteur = $this->acteur();
        $type = TypeRapport::from($this->onglet);
        $tableau = app(ServiceRapports::class)->calculer($type, $acteur, $this->filtres());
        $calcule = now();

        $liste = range(now()->year, min(app(ServiceRapports::class)->premiereAnnee($acteur), now()->year));

        return view('livewire.rapports.index', [
            'tableau' => $tableau, 'type' => $type, 'types' => TypeRapport::cases(), 'zone' => $this->zone, 'estAdmin' => $acteur->estAdmin(),
            'annees' => $liste, 'calculeLe' => $calcule, 'periode' => $this->filtres()->libellePeriode(),
            'pairs' => $acteur->estAdmin() && $type === TypeRapport::Pair
                ? User::query()->pairs()->whereIn('statut', [StatutUtilisateur::Actif->value, StatutUtilisateur::Suspendu->value])->orderBy('nom')->orderBy('prenom')->limit(300)->get(['ulid', 'prenom', 'nom'])
                : collect(),
            'categories' => $type === TypeRapport::Violence ? CategorieCas::query()->orderBy('ordre')->orderBy('libelle')->get(['id', 'libelle']) : collect(),
            'violences' => $type === TypeRapport::Categorie ? TypeViolence::query()->orderBy('ordre')->orderBy('libelle')->get(['id', 'libelle']) : collect(),
            'peutExporter' => $acteur->can('rapports.exporter') && $acteur->can('exports.exporter'),
            'formats' => FormatExport::cases(),
            'graphique' => array_filter($tableau->serie, static fn (int|float|null $v): bool => $v !== null && $v > 0) !== [] ? [
                'libelles' => array_map(static fn (array $l): string => $l['libelle'], $tableau->lignes),
                'valeurs' => $tableau->serie, 'serie' => $tableau->libelleSerie, 'seuil' => $tableau->seuilMasquage,
            ] : null,
        ])->layout('layouts.app', ['title' => 'Rapports', 'breadcrumb' => [
            ['label' => 'Tableau de bord', 'url' => route('tableau-de-bord')],
            ['label' => 'Rapports'],
        ]]);
    }

    private function filtres(): FiltresRapport
    {
        $type = TypeRapport::tryFrom($this->onglet) ?? TypeRapport::General;

        return FiltresRapport::depuis([
            'annee' => $this->annee, 'mois' => $this->mois, 'du' => $this->du, 'au' => $this->au,
            'pair' => $type->accepte('pair') && $this->acteur()->estAdmin() ? $this->pair : null,
            'categorie' => $type->accepte('categorie') ? $this->categorie : null,
            'violence' => $type->accepte('violence') ? $this->violence : null,
        ]);
    }

    private function normaliser(): void
    {
        if (TypeRapport::tryFrom($this->onglet) === null) {
            $this->onglet = 'general';
        }
        $f = FiltresRapport::depuis(['annee' => $this->annee, 'mois' => $this->mois, 'du' => $this->du, 'au' => $this->au, 'pair' => $this->pair, 'categorie' => $this->categorie, 'violence' => $this->violence]);
        $this->annee = $f->annee === null ? ($this->annee === 'toutes' ? 'toutes' : '') : (string) $f->annee;
        $this->mois = $f->mois === null || $f->annee === null ? '' : (string) $f->mois;
        $this->du = $f->du ?? '';
        $this->au = $f->au ?? '';
        $this->pair = $f->pair ?? '';
        $this->categorie = $f->categorie === null ? '' : (string) $f->categorie;
        $this->violence = $f->violence === null ? '' : (string) $f->violence;
    }

    private function acteur(): User
    {
        $acteur = auth()->user();
        abort_if($acteur === null, 401);

        return $acteur;
    }
}
