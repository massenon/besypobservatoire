# UI / UX – Design system

> **Mise à jour 2026-12-09 : charte graphique GANHO v1.0** (ADR-038). Source de vérité : `C:\Projects\ganho\design-system\tokens\{tokens,components,fonts}.css` et la charte PDF. Les jetons `--gn-*` sont copiés dans `@theme static` de `resources/css/app.css` ; aucune valeur hexadécimale ailleurs (sauf e-mails et SVG). Pas de mode sombre dans l'espace administrateur (décision utilisateur) ; le thème sombre de la charte est défini mais non activé.

## 1. Jetons (résumé)
| Rôle | Jeton | Valeur | Règle |
|---|---|---|---|
| Action, lien, focus | `--gn-primary` | Indigo `#2B33C9` | seule couleur d'action (sombre : `#8FA2FF`) |
| Urgence | `--gn-danger` | SOS `#C8200E` | suppression, refus, erreur ; jamais décoratif |
| Succès | `--gn-ok` | `#17703A` | |
| Fonds | `--gn-bg`, `--gn-bg-soft` (lilas `#F8F1FF`), `--gn-bg-night` (`#0B0B14`) | | barre latérale, héros et pied de page en Nuit |
| Texte | `--gn-text` `#17132B`, `--gn-text-muted` `#55506B` | | AAA sur blanc |
| Décor | `--gn-spectrum`, `--gn-stripes` | spectre du logo | filet 4 px, bandes ; jamais porteur d'information, jamais sur SOS |
| Extensions applicatives | `--gn-field-border` `#7D7794`, `--gn-orange-text` `#A84300` | | bordure de champ et texte d'avertissement conformes AA |
Utilitaires Tailwind conservés et branchés sur ces jetons : `bg-paper`, `text-ink`, `bg-night`, `text-muted`, `bg-soft`, `font-head`, `shadow-card`.
Typographie : **Montserrat 800** (titres, boutons, libellés, en-têtes), **Arial** (texte courant), Montserrat variable auto-hébergée (`resources/fonts`, latin préchargé). Échelle `--gn-fs-*` (h1 clamp 28-40 px). Formes : rayons 10 (contrôles) / 20 (cartes de l'application, champs) / 32 px (public, authentification, modales), boutons en pastille 48 px (sm 44 px), ombres `--gn-shadow-sm|md|lg`, espacement base 4 px. Mouvement : 120 / 200 / 320 ms, `transform` et `opacity` seulement ; `prefers-reduced-motion` ramène tout à 1 ms.
Interdits (charte) : hexadécimal dans un composant, bordure colorée latérale sur une carte, texte dégradé sur fond clair, couleur seule pour un état, `outline: none` sans substitut, icône sans libellé.

## 2. Composants (classes `bp-*` via `@apply`, composants Blade `<x-ui.*>`)
### Boutons `<x-ui.button>`
Variantes (classes `bp-btn-*`) : `primary` (fond indigo, texte blanc), `secondary` (bordure indigo), `ghost`, `danger` (rouge SOS, suppressions et refus), `light` et `on-night` (sur fond Nuit). Tailles : `sm` 36 px, `md` 44 px (défaut), `lg` 52 px ; cible tactile ≥ 44 px (WCAG 2.5.8 : ≥ 24 px minimum absolu). États : hover (assombrit 8 %), focus-visible, active, `disabled` (aria-disabled + opacité .55, pas de `pointer-events` seul), `loading` (`wire:loading.attr="disabled"`, spinner, texte conservé). Une seule action `primary` par zone.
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
`ouvert` (bleu), `en_cours` (violet), `transmis` (orange foncé), `clos` (vert), `archive` (gris-encre), `en_attente` (orange foncé), `suspendu` (rouge). Pastille teintée (11 % de la couleur), toujours **icône + texte**, contraste AA vérifié par axe-core.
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

## 8. Gabarits et marque (2026-12-09)
Public : barre Nuit sticky à effet verre (logo à lettres blanches + « BESYPO Observatoire »), héros Nuit avec cadre en arche (photo Pexels `photo-amitie.webp`, `alt` et `title`), sections alternées, pied de page Nuit. Authentification : deux volets (Nuit avec logo, accroche et arche ≥ 1024 px ; carte blanche 32 px), logo en couleur au-dessus de la carte sous 1024 px. Application : barre latérale Nuit (272 px, 76 px entre 1024 et 1279), entrée active en indigo plein, filet spectre 4 px en tête, barre du haut blanche, cartes 20 px à bordure fine. **Écran de masquage rapide : aucune marque** (D-43). E-mails : bandeau Nuit, logo PNG, filet spectre, bouton indigo (`resources/views/vendor/mail`). Icônes et manifeste : `public/images/ganho`, `public/manifest.webmanifest`. Écrans d'erreur : même carte, code en sur-titre.
