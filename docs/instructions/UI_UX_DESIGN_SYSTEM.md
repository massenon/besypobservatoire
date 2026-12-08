# UI / UX – Design system

> **Mise à jour 2026-12-07** : pas de mode sombre ; statuts de cas `ouvert / en_cours / transmis / clos` ; identifiants publics ULID. Voir [DECISIONS.md](DECISIONS.md).

Source de vérité : `C:\Projects\ganho\besyp-refonte\assets\css\refonte.css` (tokens `:root`), `assets/css/cookies.css`, `besyp-site`. Application = **Tailwind** dont le thème est branché sur ces tokens (jamais de valeur hexadécimale en dur dans une vue). L'espace privé est plus sobre que le site public : mêmes tokens, densité plus forte.

## 1. Tokens
### Couleurs (reprises de `refonte.css`)
| Token CSS | Valeur | Usage |
|---|---|---|
| `--night` | `#0B0B14` | fond nuit, sidebar sombre, texte sur clair fort |
| `--ink` | `#17132B` | texte principal |
| `--muted` | `#55506B` | texte secondaire (contraste AA sur blanc) |
| `--paper` | `#fff` | surfaces |
| `--soft` | `#F8F1FF` | fonds de sections, lignes alternées, hover |
| `--violet` | `#5B2BB8` | couleur primaire (boutons principaux, liens, état actif) |
| `--indigo` | `#2B33C9` | focus, liens secondaires |
| `--sky` | `#0A66E8` | information |
| `--teal` / `--mint` | `#0F8B6D` | succès |
| `--leaf` | `#2E7A12` | succès fort, positif |
| `--sun` | `#FFBE05` | alerte douce, focus sur fond sombre |
| `--flame` / `--orange` | `#D24E08` | avertissement |
| `--red` | `#C8200E` | danger, suppression |
| `--spectrum` | dégradé 8 couleurs | filet décoratif (1 seul par page, 4 px) |

**Pas de mode sombre** (décision client 2026-12-07) : une seule palette claire, aucune classe `dark`, aucune bascule. Toute couleur d'état est vérifiée AA (ratio ≥ 4,5 texte, ≥ 3 UI).

Tailwind (`tailwind.config.js` ou `@theme` v4) :
```css
@theme {
  --color-night: #0B0B14; --color-ink: #17132B; --color-muted: #55506B;
  --color-soft: #F8F1FF; --color-violet: #5B2BB8; --color-indigo: #2B33C9;
  --color-sky: #0A66E8; --color-teal: #0F8B6D; --color-leaf: #2E7A12;
  --color-sun: #FFBE05; --color-flame: #D24E08; --color-danger: #C8200E;
  --font-sans: Montserrat, "Segoe UI", Roboto, Arial, sans-serif;
  --radius-card: 28px; --radius-ctl: 12px; --radius-pill: 999px;
  --shadow-card: 0 14px 40px rgba(23,19,43,.14);
}
```
### Typographie
Montserrat variable (100-900), **auto-hébergée** en WOFF2 `latin` + `latin-ext` (`font-display: swap`, `unicode-range` comme `refonte.css`), préchargement de la graisse variable latin uniquement. Échelle : corps 1rem/1.65 ; H1 `clamp(1.75rem, 2.2vw+1rem, 2.5rem)` 800 ; H2 1.5rem 700 ; H3 1.25rem 700 ; H4 1.0625rem 600 ; petit 0.875rem ; tableau 0.9375rem ; interdits : < 14 px, texte justifié, tout en capitales > 3 mots.
### Espacements, rayons, ombres, bordures
Échelle 4 px : 4, 8, 12, 16, 24, 32, 48, 64. Gouttières : 16 (mobile), 24 (tablette), 32 (desktop). Conteneur max 1200 px (public), 1440 (application). Rayons : cartes/modales 28 px sur public, **16 px** dans l'application (`--radius-card-app`), contrôles 12 px, pastilles 999 px. Ombres : carte `--shadow-card`, offcanvas `0 0 48px rgba(11,11,20,.35)`. Bordures : 1 px `rgba(23,19,43,.12)` (nuit : `.14` blanc) ; focus : `outline: 3px solid var(--indigo); outline-offset: 3px` (sur sombre : `--sun`).

## 2. Composants (classes `bp-*` via `@apply`, composants Blade `<x-ui.*>`)
### Boutons `<x-ui.button>`
Variantes : `primary` (fond violet, texte blanc), `secondary` (bordure violet, fond transparent), `ghost`, `danger` (rouge, réservé aux suppressions), `link`. Tailles : `sm` 36 px, `md` 44 px (défaut), `lg` 52 px ; cible tactile ≥ 44 px (WCAG 2.5.8 : ≥ 24 px minimum absolu). États : hover (assombrit 8 %), focus-visible, active, `disabled` (aria-disabled + opacité .55, pas de `pointer-events` seul), `loading` (`wire:loading.attr="disabled"`, spinner, texte conservé). Une seule action `primary` par zone.
```blade
<x-ui.button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="save">
  <span wire:loading.remove wire:target="save">Enregistrer</span>
  <span wire:loading wire:target="save" role="status">Enregistrement…</span>
</x-ui.button>
```
### Boutons d'accès rapide `<x-ui.quick-action>`
Tuile 96-120 px : icône 24 px, libellé court (≤ 3 mots), éventuel compteur. Grille 4/3/2/1 colonnes (1440/1024/768/390). Ex. admin : « Nouveau pair », « Nouvelle victime », « Cas à attribuer », « Exporter ». Pair : « Déclarer un cas », « Ajouter une victime », « Mes cas ouverts ».
### Formulaires
Label **visible** au-dessus (jamais placeholder seul), `for`/`id` liés, aide `aria-describedby`, erreur sous le champ `role="alert"` + icône + texte (pas la couleur seule), `aria-invalid="true"`. Champs 44 px, rayon 12 px, bordure 1 px ; obligatoire = « (obligatoire) » dans le label, pas seulement `*`. `autocomplete` correct (`given-name`, `email`, `tel`, `new-password`). Validation temps réel : `wire:model.blur` (jamais `.live` sur texte long) ; mot de passe : `.live.debounce.400ms`. Groupes dans `<fieldset><legend>`. Boutons de formulaire alignés à droite desktop, pleine largeur mobile.
### Tables `<x-ui.table>` (voir RESPONSIVE_BEHAVIOR_INSTRUCTION)
`<table>` sémantique, `<caption class="sr-only">`, `<th scope="col">`, tri via `<button>` dans `th` avec `aria-sort`, ligne zébrée `--soft`, survol `--soft`, hauteur de ligne 52 px, actions en dernière colonne (menu « Actions » ≤ 3 icônes avec `title` et `aria-label`). Pagination serveur 25 par défaut (10/25/50/100).
### Cartes KPI `<x-ui.kpi>`
Carte `paper`, titre 14 px muted, valeur 32 px 800, variation (flèche + texte, pas couleur seule), lien englobant (toute la carte cliquable : `<a>` avec nom accessible « Voir les cas ouverts : 12 »), icône décorative `aria-hidden`. Squelette pendant chargement.
### Badges de statut `<x-ui.badge>`
`ouvert` (sky), `en_cours` (violet), `transmis` (flame), `clos` (leaf), `archive` (muted), `en_attente` (sun sur fond sombre texte night), `suspendu` (red). Toujours **icône + texte**. Contraste AA.
### Offcanvas `<x-ui.offcanvas>` et modales `<x-ui.modal>`
Voir MODAL_FORMULAIRE_CRUD_INSTRUCTION. Offcanvas droite 480 px (desktop), plein écran sous 768 px. Modale 560 px max, `<dialog>` natif.
### Autres
Onglets (`role=tablist`), accordéons (`<details>` ou Alpine avec `aria-expanded`), fil d'Ariane, pagination (`<nav aria-label="Pagination">`), états vides (illustration SVG décorative + phrase + action), squelettes, toasts (TOAST_INSTRUCTION), avatar (initiales si pas de photo, `alt` et `title` = nom).

## 3. Images (R-IMG)
R-IMG-1. Toute `<img>` a `alt` **et** `title` non vides, sauf décoration pure (`alt=""` + `aria-hidden`; le client impose alt et title : une image décorative est mise en CSS `background` plutôt qu'en `<img>`).
R-IMG-2. `width` et `height` fixés (CLS 0), `loading="lazy"` hors LCP, `decoding="async"`, WebP/AVIF + `srcset`.
R-IMG-3. Composant `<x-ui.img src alt title width height>` qui **refuse** de se rendre sans alt/title (exception en local/CI).
R-IMG-4. Photos de victimes : stockage privé, servies par route signée, jamais indexables, `alt` = « Photo de profil de {prénom} » ; option d'initiales par défaut.

## 4. Hiérarchie de titres
Un seul `<h1>` par page (titre de la page, dans l'en-tête de page). Sections `h2`, sous-sections `h3`, éléments de cartes `h4`. Pas de saut de niveau, pas de titre choisi pour sa taille (utiliser des classes). Les titres de carte KPI sont des `<h2 class="sr-only">` regroupés ou `<p>` ; vérifié par test automatisé (axe `heading-order`, `page-has-heading-one`).

## 5. Accessibilité (WCAG 2.2 AA) – règles
R-A11Y-1 Lien d'évitement « Aller au contenu » en premier. R-A11Y-2 `:focus-visible` 3 px, jamais `outline:none` sans substitut. R-A11Y-3 Navigation clavier complète, ordre logique, pas de piège (sauf modales avec Échap). R-A11Y-4 Cible tactile ≥ 24x24 (visée 44). R-A11Y-5 Pas d'authentification par test cognitif : autoriser le collage dans les champs mot de passe (WCAG 3.3.8), gestionnaires de mots de passe compatibles. R-A11Y-6 Pas d'information par la couleur seule. R-A11Y-7 `prefers-reduced-motion` : transitions ≤ 0 ms. R-A11Y-8 Zoom 200 %/reflow 320 px sans défilement horizontal (hors table dans son conteneur scrollable focusable). R-A11Y-9 Messages dynamiques dans `aria-live`. R-A11Y-10 `lang="fr"`. R-A11Y-11 Aide cohérente (WCAG 3.2.6) : lien « Aide / Contact » au même emplacement sur toutes les pages. R-A11Y-12 Saisie redondante évitée (3.3.7) : le wizard conserve les données.

## 6. États d'interface
Chaque composant doit couvrir : repos, hover, focus, actif, désactivé, chargement, vide, erreur, succès. Une page sans les 3 états données (chargement/vide/erreur) est refusée en revue.

## 7. Critères d'acceptation
- [ ] `grep -rE "#[0-9a-fA-F]{3,6}" resources/views` ne renvoie rien (hors SVG).
- [ ] Montserrat servie localement, pas de requête Google Fonts.
- [ ] axe-core : 0 violation sérieuse/critique sur 100 % des pages, .
- [ ] Revue visuelle aux 4 largeurs (RESPONSIVE_BEHAVIOR_INSTRUCTION).
