# Modales et offcanvas CRUD

> **Mise à jour 2026-12-07** : identifiants publics = ULID (colonne `ulid`) ; statuts de cas `ouvert / en_cours / transmis / clos` ; pas de mode sombre. Voir [DECISIONS.md](DECISIONS.md).

## 1. Quand utiliser quoi
| Contenu | Composant |
|---|---|
| Formulaire court (≤ 8 champs : catégorie, type de violence, suivi, victime rapide) | **Offcanvas droit** (`<x-ui.offcanvas>`) |
| Détail lecture (aperçu rapide d'une ligne) | Offcanvas droit |
| Confirmation simple, choix | Modale `<x-ui.modal>` (`<dialog>`) |
| Formulaire long (déclaration de cas, pair complet) | **Page plein écran**, pas de modale |
| Suppression | SweetAlert2 (MODAL_DELETE_POPUP_WARNING) |

## 2. Règles (R-M)
R-M1 Utiliser `<dialog>` natif (`showModal()`) : focus piégé, `Échap` natif, `::backdrop`, `inert` du fond gratuits. Offcanvas = `<dialog>` stylé en panneau. R-M2 `aria-labelledby` -> titre (`h2`), `aria-describedby` si texte d'aide. R-M3 À l'ouverture : focus sur le premier champ (création/édition) ou sur le titre (détail) ; à la fermeture : retour **au déclencheur** (mémoriser `document.activeElement`). R-M4 Fermeture : bouton ✕ (`aria-label="Fermer"`), `Échap`, clic sur le fond (désactivé si formulaire modifié -> confirmation « Abandonner les modifications ? »), bouton Annuler. R-M5 Le défilement du fond est bloqué ; le contenu long défile dans la modale (`max-height: 100dvh`, en-tête et pied collants). R-M6 Animation ≤ 200 ms (translate/opacity), désactivée en `prefers-reduced-motion`. R-M7 Un seul niveau de modale (pas de modale dans une modale). R-M8 L'état d'ouverture est dans le composant (`public bool $open`) ou événement ; l'URL ne change pas (sauf détail : `?voir=<ulid>` autorisé). R-M9 Mobile < 768 px : plein écran, bouton d'action collé en bas. R-M10 Le composant est monté **une fois par page**, pas une fois par ligne.

## 3. Composant Livewire standard
Une classe de base + un trait pour toutes les entités CRUD.
```php
abstract class CrudPanel extends Component
{
    use AuthorizesRequests, Toasts;

    #[Locked] public ?string $ulid = null;      // null = création
    public bool $open = false;
    public string $mode = 'create';             // create|edit|show
    abstract protected function modelClass(): string;
    abstract protected function form(): \Livewire\Form;

    #[On('crud:open')]
    public function open(string $mode, ?string $ulid = null): void
    {
        $this->mode = $mode; $this->ulid = $ulid; $this->form()->reset(); $this->resetValidation();
        if ($ulid) { $m = $this->modelClass()::where('ulid',$ulid)->firstOrFail(); $this->authorize($mode === 'show' ? 'view' : 'update', $m); $this->form()->fill($m); }
        else { $this->authorize('create', $this->modelClass()); }
        $this->open = true;
    }
    public function save(): void
    {
        $this->form()->validate();
        $m = $this->ulid ? $this->modelClass()::where('ulid',$this->ulid)->firstOrFail() : null;
        $m ? $this->authorize('update', $m) : $this->authorize('create', $this->modelClass());
        DB::transaction(fn () => $this->persist($m));
        $this->open = false;
        $this->toast('success', $m ? 'Modifications enregistrées.' : 'Élément créé.');
        $this->dispatch('crud:saved');            // la liste se rafraîchit via #[On('crud:saved')]
    }
    public function close(): void { $this->open = false; }
}
```
Exemple concret : `App\Livewire\Admin\Referentiels\Categories` = liste + `CategorieForm` (Form Object : `#[Validate('required|string|min:2|max:80|unique:categories,libelle')] public string $libelle`; l'unicité ignore l'enregistrement édité via `Rule::unique(...)->ignore($this->ulid,'ulid')`).

## 4. Vue de l'offcanvas
```blade
<x-ui.offcanvas wire:model="open" :title="$mode === 'create' ? 'Nouvelle catégorie' : 'Modifier la catégorie'">
  <form wire:submit="save" novalidate class="space-y-4">
    <x-ui.field label="Libellé" name="form.libelle" required>
      <x-ui.input wire:model.blur="form.libelle" autocomplete="off" maxlength="80" />
    </x-ui.field>
    <x-ui.field label="Description" name="form.description"><x-ui.textarea wire:model.blur="form.description" rows="3" /></x-ui.field>
    <x-ui.toggle wire:model="form.actif" label="Actif" />
    <x-slot:footer>
      <x-ui.button type="button" variant="ghost" wire:click="close">Annuler</x-ui.button>
      <x-ui.button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="save">Enregistrer</x-ui.button>
    </x-slot:footer>
  </form>
</x-ui.offcanvas>
```
`<x-ui.field>` rend label, aide, message d'erreur `role="alert"` (`@error`) et pose `aria-invalid`/`aria-describedby`. Sur erreur de validation : focus automatique sur le premier champ invalide (`$this->dispatch('focus-first-error')`) et toast warning (TOAST).

## 5. Validation (R-V)
R-V1 Règles dans des **Form Objects** (`app/Livewire/Forms`), partagées avec l'API éventuelle ; messages en français (`lang/fr/validation.php`, attributs nommés). R-V2 Temps réel : `wire:model.blur` (validation du champ à la sortie) via `updated()`/`#[Validate]` ; `.live.debounce` seulement pour unicité asynchrone et robustesse du mot de passe. R-V3 Erreurs sous le champ **et** résumé en haut de formulaire si ≥ 3 erreurs (`role="alert"`, liens vers les champs). R-V4 Serveur seul fait foi : revalider à `save()`. R-V5 Prévention du double envoi : `wire:loading.attr="disabled"` + clé d'idempotence pour création. R-V6 Pas de perte de saisie sur erreur. R-V7 Champs sensibles `autocomplete="off"`, pas de valeur dans les `title`.

## 6. Détail (mode `show`)
Liste de définition `<dl>` (libellés/valeurs), badge de statut, lien « Ouvrir la fiche complète », bouton « Modifier » si autorisé. Données sensibles affichées à la demande (`Afficher le récit` -> journalisé).

## 7. Création, édition, détail : parcours attendu
```mermaid
sequenceDiagram
  participant U as Utilisateur
  participant L as Liste
  participant P as Offcanvas (CrudPanel)
  U->>L: clic « Nouveau »
  L->>P: dispatch crud:open(create)
  P-->>U: focus 1er champ
  U->>P: saisie + Enregistrer
  P->>P: validate + authorize + transaction
  alt valide
    P-->>L: crud:saved + toast succès
    P-->>U: fermeture, focus sur le bouton « Nouveau »
  else invalide
    P-->>U: erreurs + focus 1er champ invalide
  end
```

## 8. Critères d'acceptation
- [ ] Clavier seul : ouvrir, remplir, enregistrer, fermer (Échap), focus restitué.
- [ ] Lecteur d'écran : titre annoncé à l'ouverture, erreurs annoncées.
- [ ] Fermer avec modifications -> demande de confirmation.
- [ ] Un test Livewire par entité : création valide, validation invalide, édition, autorisation refusée (403), unicité en édition.
- [ ] 390 px : panneau plein écran, boutons accessibles sans défilement caché.
