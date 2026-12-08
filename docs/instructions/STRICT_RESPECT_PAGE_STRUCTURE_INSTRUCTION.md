# Structure obligatoire de chaque page

Toute page de l'espace privé suit **exactement** cet ordre. Une page qui s'en écarte est refusée en revue (grille AUDIT_DE_CONCEPTION §6).

## 1. Ordre des blocs
| # | Bloc | Composant Blade | Obligatoire | Notes |
|---|---|---|---|---|
| 1 | Fil d'Ariane | `<x-layout.breadcrumb>` | oui (sauf tableau de bord) | dans le layout |
| 2 | En-tête de page | `<x-ui.page-header>` | oui | `h1`, sous-titre 1 phrase, actions primaires à droite (≤ 2) |
| 3 | Accès rapides | `<x-ui.quick-actions>` | tableaux de bord seulement | 3-4 tuiles |
| 4 | KPIs | `<x-ui.kpi-grid>` | listes et tableaux de bord | 3-4 cartes cliquables |
| 5 | Barre d'outils | `<x-ui.toolbar>` | listes | recherche, filtres, tri, densité, export, réinitialiser |
| 6 | Contenu principal | `<x-ui.table>` ou formulaire/fiche/graphique | oui | |
| 7 | Pagination | `<x-ui.pagination>` | listes | + sélecteur par page |
| 8 | États | `<x-ui.state>` | oui | chargement, vide, erreur : jamais d'espace blanc |
| 9 | Modales/offcanvas | `<x-ui.offcanvas>`, `<x-ui.modal>` | si CRUD | déclarés en fin de composant |

## 2. Squelette type d'une page liste
```blade
<div>
  <x-ui.page-header title="Cas" subtitle="Tous les cas déclarés sur la période.">
    <x-slot:actions><x-ui.button wire:click="$dispatch('open-form')" variant="primary">Déclarer un cas</x-ui.button></x-slot:actions>
  </x-ui.page-header>

  <section aria-labelledby="kpi-titre">
    <h2 id="kpi-titre" class="sr-only">Indicateurs clés</h2>
    <x-ui.kpi-grid>
      <x-ui.kpi label="Cas ouverts" :value="$kpis['ouverts']" :href="route('admin.cas.index',['statut'=>'ouvert'])" />
      …
    </x-ui.kpi-grid>
  </section>

  <section aria-labelledby="liste-titre">
    <h2 id="liste-titre" class="sr-only">Liste des cas</h2>
    <x-ui.toolbar>
      <x-ui.search wire:model.live.debounce.300ms="q" label="Rechercher un cas" />
      <x-ui.select wire:model.live="statut" label="Statut" :options="$statuts" />
      <x-ui.button variant="ghost" wire:click="resetFilters">Réinitialiser</x-ui.button>
    </x-ui.toolbar>

    <div wire:loading.delay.short class="…"><x-ui.skeleton-table :rows="8" /></div>
    <div wire:loading.remove.delay.short>
      @if($rows->isEmpty()) <x-ui.empty title="Aucun cas" text="…" :cta="…" />
      @else <x-ui.table :caption="'Liste des cas'">…</x-ui.table> {{ $rows->links('pagination.bp') }} @endif
    </div>
  </section>
</div>
```
## 3. Nomenclature
- Classes Livewire : `App\Livewire\{Zone}\{Module}\{Index|Show|Form|Create}` ; tables `…Table` seulement si extraites. Vues : `resources/views/livewire/{zone}/{module}/{index|show|form}.blade.php` (kebab).
- Composants UI : `x-ui.*` (génériques, sans logique métier), `x-layout.*`, `x-domain.*` (ex. `x-domain.statut-cas`).
- Routes : `{zone}.{module}.{action}` (`admin.cas.index`, `pair.cas.show`). URL en français minuscule, pluriel (`/admin/cas`, `/pair/victimes`).
- Propriétés Livewire de liste : `$q` (recherche), `$tri` + `$sens`, `$page`, `$parPage`, filtres nommés comme la colonne (`$statut`, `$categorie`). Toutes avec `#[Url]`.
- Traits : `WithTableState` (tri, pagination, URL), `Toasts`, `ConfirmsDeletion`.
- Identifiants DOM : `{module}-{element}` (`cas-recherche`).

## 4. Règles
R-S1 Un `h1` ; sections `h2` avec `aria-labelledby`. R-S2 Aucun CSS ni JS inline dans la vue de page (classes utilitaires et composants). R-S3 Aucune logique de requête dans la vue : `#[Computed] rows()` dans la classe. R-S4 Pagination serveur obligatoire (`paginate()`), jamais `->get()` d'une table entière. R-S5 L'état de liste (recherche, filtres, tri, page) vit dans l'URL (`#[Url]`) : partageable, Retour du navigateur cohérent. R-S6 Chaque page expose son `title`, `description`, breadcrumb. R-S7 `wire:key` sur chaque ligne (`wire:key="cas-{{ $c->id }}"`). R-S8 Pas de lien `href="#"`. R-S9 Une page de formulaire (création plein écran) : en-tête, formulaire (fieldsets), barre d'actions collante en bas (Annuler / Enregistrer). R-S10 Fiche détail : en-tête (titre, statut, actions), onglets, panneaux.

## 5. Page « fiche » (Show)
En-tête : titre + badge de statut + actions ; bloc résumé (4 champs clés) ; onglets `role=tablist` (Informations, Suivi, Historique, Documents) ; chaque panneau charge **paresseusement** (`#[Lazy]`) ; breadcrumb jusqu'à la liste.

## 6. Critères d'acceptation
- [ ] Test d'architecture : chaque composant de page contient un `x-ui.page-header` (Pest `expect(view)->toContain`).
- [ ] Revue visuelle : ordre des blocs conforme aux 4 largeurs.
- [ ] `grep -rn "<style\|style=\"" resources/views/livewire` : 0.
- [ ] 100 % des listes paginées côté serveur et avec 3 états.
