# Gabarits Blade (layouts)

> **Mise à jour 2026-12-07** : pas de mode sombre ; bouton de masquage rapide dans la barre du haut ; Alpine en build CSP (composants `Alpine.data`) ; emplacement des gabarits. Voir [DECISIONS.md](DECISIONS.md).

## 1. Arborescence
```
resources/views/
  layouts/ public.blade.php   auth.blade.php   app.blade.php
  components/ layout/{sidebar,topbar,breadcrumb,offcanvas-nav,skip-link,page-header,footer}.blade.php
              ui/*.blade.php
  livewire/…  pages/…  errors/…
```
Les composants Livewire de page déclarent `#[Layout('layouts.app')]` et `#[Title('…')]`. Le titre, la description et le `robots` passent par des propriétés de layout.

## 2. Squelette commun (`<head>` + `<body>`)
```blade
<!doctype html>
<html lang="fr">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>{{ $title ?? 'Observatoire' }} | {{ config('app.name') }}</title>
  <meta name="description" content="{{ $description ?? '' }}">
  <meta name="robots" content="{{ $robots ?? 'noindex, nofollow' }}">
  <link rel="preload" href="{{ Vite::asset('resources/fonts/Montserrat-latin-normal.woff2') }}" as="font" type="font/woff2" crossorigin>
  @vite(['resources/css/app.css','resources/js/app.js'])
  @livewireStyles
</head>
<body class="bg-paper text-ink" data-toast='@json(session("toast"))'>
  <x-layout.skip-link />   {{-- <a href="#contenu" class="skip-link">Aller au contenu</a> --}}
  {{ $slot }}
  @persist('toasts') <div id="bp-toasts" aria-live="polite"></div> @endpersist
  @livewireScripts
</body>
</html>
```
`@livewireScripts` et `@vite` : Livewire 4 injecte son JS automatiquement ; il fournit Alpine (**build CSP** avec `'csp_safe' => true`, donc pas d'expression inline complexe : les composants sont déclarés dans `resources/js/shell.js` avec `Alpine.data()` sur l'événement `alpine:init`). Le nonce CSP est lu par Livewire et Vite via `Vite::cspNonce()` (SECURITE_LOGIN §4). Les gabarits sont des composants Blade anonymes `resources/views/components/layouts/*` (DECISIONS ADR-020).

## 3. Les trois gabarits
| Gabarit | Usage | Contenu | Robots |
|---|---|---|---|
| `public` | accueil, pages légales, erreurs publiques | en-tête (logo, menu, burger), `<main id="contenu">`, pied de page avec liens légaux, filet `--spectrum` | `index,follow` sauf erreurs/connexion |
| `auth` | connexion, inscription, reset, 2FA, vérification | carte centrée 440 px (wizard 560), logo `<a>`, `<main>`, lien d'aide, pas de menu | `noindex,nofollow` |
| `app` | tout l'espace privé | sidebar + topbar + zone de contenu | `noindex,nofollow` + en-tête `X-Robots-Tag` |

## 4. Gabarit `app`
```blade
<x-layouts.base :title="$title" robots="noindex, nofollow">
<div class="app-shell" x-data="appShell" @keydown.escape.window="close" data-quick-hide-root>
  <x-layout.sidebar class="hidden lg:flex" />                       {{-- ≥ 1024 --}}
  <x-layout.offcanvas />                           {{-- < 1024 --}}
  <div class="app-main">
    <x-layout.topbar />
    <main id="contenu" tabindex="-1" class="app-content">
      <x-layout.breadcrumb :items="$breadcrumb ?? []" />
      {{ $slot }}
    </main>
  </div>
</div>
</x-layouts.base>
```
### Sidebar
Largeur 264 px (desktop 1440), repliable à 72 px (icônes + `title`/tooltip) à 1024-1279 px par défaut ; masquée sous 1024 px (remplacée par l'offcanvas). `<nav aria-label="Navigation principale">` ; groupes par rôle :
- Admin : Tableau de bord ; Pairs (Liste, Approbations) ; Victimes ; Cas ; Suivis ; Référentiels (Catégories, Types de violence) ; Rapports ; Exports ; Journal ; Paramètres.
- Pair : Tableau de bord ; Déclarer un cas ; Mes cas ; Mes victimes ; Référentiels.
Élément actif : `aria-current="page"`, fond `--soft`, barre violette 3 px à gauche (jamais la couleur seule). Éléments filtrés par `@can`. Liens `wire:navigate` (+ `wire:navigate.hover` pour précharger au survol). Pied : avatar, nom, « Mon profil », « Se déconnecter » (formulaire POST).
### Topbar
Hauteur 64 px, sticky. Gauche : burger (< 1024, `aria-expanded`, `aria-controls`), recherche globale (optionnelle, `role="search"`). Droite : bouton **« Masquer »** (masquage rapide, raccourci Alt+Maj+M : voir DECISIONS ADR-013), cloche notifications, menu utilisateur (`<details>`, `aria-haspopup="menu"`). Indicateur de navigation Livewire : barre de progression fine (config `livewire.navigate.show_progress_bar`, couleur `--violet`).
### Offcanvas mobile
`<dialog>`/panneau gauche 320 px max (88 % de l'écran), fond `--night`, overlay `rgba(11,11,20,.5)`, focus piégé (`x-trap.noscroll`), fermeture : Échap, clic overlay, bouton ✕, clic sur un lien. Au retour, le focus revient au burger. Défilement du fond bloqué.
### Fil d'Ariane
`<nav aria-label="Fil d'Ariane"><ol>` avec `aria-current="page"` sur le dernier ; JSON-LD inutile (privé). Masqué en 390 px sauf « ← parent » (lien retour).
### `<main>` et focus
Un seul `<main id="contenu" tabindex="-1">` par page. Après `wire:navigate`, au hook `livewire:navigated`, focus déplacé sur le `<h1>` (tabindex -1) et titre du document mis à jour ; annonce `aria-live` « Page : {titre} ».
```js
document.addEventListener('livewire:navigated', () => {
  const h1 = document.querySelector('main h1'); if (h1) { h1.setAttribute('tabindex','-1'); h1.focus({preventScroll:false}); }
});
```

## 5. `wire:navigate`
R-L1 Tous les liens internes : `wire:navigate`. Exceptions : téléchargements, déconnexion (formulaire POST), liens externes, passage public -> privé (login) si CSP nonce change. R-L2 `@persist` pour sidebar scroll, toasts, cloche. R-L3 Scripts de page : `@assets`/`@script` Livewire ou Alpine `x-data` (idempotents) ; **jamais** `DOMContentLoaded` (ne se rejoue pas) -> utiliser `livewire:navigated`. R-L4 `data-navigate-once` sur les `<script>` de layout rechargés. R-L5 Nettoyage des intervalles/écouteurs au `livewire:navigating`. R-L6 Zone privée -> pas de cache de page navigateur (en-têtes `no-store` : le bouton Retour ne ré-affiche pas des données après déconnexion : au `pageshow` avec `persisted`, recharger). R-L7 Page d'erreur 419/401 en navigation : redirection complète.

## 6. Critères d'acceptation
- [ ] Tab -> premier arrêt = lien d'évitement ; activé, focus sur `<main>`.
- [ ] Une seule balise `<main>` ; un seul `h1` ; `<nav>` étiquetées distinctement.
- [ ] Navigation sans rechargement complet (onglet Réseau : une seule requête document au premier chargement).
- [ ] Burger fonctionnel 390/768 ; sidebar fixe 1024/1440 ; focus rendu au burger à la fermeture.
- [ ] Audit axe `landmark-*` sans erreur.
