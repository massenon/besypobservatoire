# Performance : charger vite

Objectifs : Lighthouse **> 90** (Performance, Accessibilité, Bonnes pratiques, SEO sur les pages publiques) ; chargement perçu **< 2 s** (LCP ≤ 2,0 s sur profil mobile 4G simulé, ≤ 1,2 s desktop) ; navigation interne `wire:navigate` ≤ 300 ms perçus.

## 1. Budgets
| Mesure | Budget |
|---|---|
| LCP | ≤ 2,0 s (mobile), ≤ 1,2 s (desktop) |
| CLS | ≤ 0,05 |
| INP | ≤ 200 ms |
| TBT | ≤ 200 ms |
| JS initial (gzip) | ≤ 150 Ko (Livewire + Alpine inclus ~60 Ko) ; Chart.js, SweetAlert2 en `import()` à la demande (SweetAlert2 ~25 Ko gz : chargé au premier toast) |
| CSS (gzip) | ≤ 40 Ko (Tailwind purgé) |
| Polices | 1 fichier variable latin WOFF2 ≤ 40 Ko préchargé |
| Image héro/LCP | ≤ 80 Ko |
| Requêtes SQL par page | ≤ 15 (0 N+1) ; temps SQL ≤ 80 ms |
| TTFB | ≤ 300 ms (OPcache + cache de config) |
Les budgets sont vérifiés en CI (Lighthouse CI, `size-limit`).

## 2. Front
R-P1 **Vite** : `npm run build`, hachage des fichiers, découpage par route (`manualChunks` : `vendor-charts`, `vendor-swal`), `build.target: 'es2022'`, `cssCodeSplit`. Précharger (`<link rel="modulepreload">` géré par Vite). R-P2 Tailwind v4/v3 `content` limité à `resources/views`, `app/Livewire` ; aucune bibliothèque CSS tierce (Bootstrap/jQuery legacy supprimés). R-P3 Montserrat auto-hébergée, `font-display: swap`, sous-ensemble latin + latin-ext, `preload` du latin seulement. R-P4 **Images** : WebP (AVIF si possible) générés au build ou à l'upload (`intervention/image`), `srcset` 320/640/960/1440 + `sizes`, `width`/`height`, `loading="lazy"` sauf LCP (`fetchpriority="high"`), `decoding="async"`, alt **et** title (UI_UX §3). R-P5 Icônes : sprite SVG inline unique (pas de Font Awesome/Material via CDN). R-P6 Zéro script/CSS tiers bloquant, zéro CDN. R-P7 Pas de service worker cachant les pages privées ; si PWA : cache des assets versionnés seulement, `Cache-Control: no-store` sur les pages authentifiées, page `/hors-ligne` statique.

## 3. Livewire et navigation
R-P8 `wire:navigate` sur tous les liens internes ; `wire:navigate.hover` sur la sidebar (préchargement au survol, 60 ms). R-P9 `#[Lazy]` + placeholder squelette pour les blocs lourds (graphiques, onglets non actifs, listes secondaires du tableau de bord). R-P10 `wire:model.live.debounce.300ms` pour la recherche ; `.blur` pour les formulaires ; **jamais** `.live` sans debounce. R-P11 `#[Computed]` pour les requêtes ; ne pas stocker de collections Eloquent dans des propriétés publiques (utiliser des identifiants ou `#[Computed]`). R-P12 `wire:loading.delay` pour éviter les clignotements ; `wire:target` précis. R-P13 `wire:poll.visible` uniquement, ≥ 30 s. R-P14 Pagination serveur (`paginate(25)`, `simplePaginate` si le total n'est pas affiché).

## 4. Serveur et base
R-P15 **Eager loading** systématique (`with()`, `withCount()`), `Model::preventLazyLoading(! app()->isProduction())` activé : le N+1 devient une exception en dev/CI. R-P16 **Index** (voir BASE_DE_DONNEES) : `cas(pair_id, statut)`, `cas(statut, created_at)`, `cas(victime_id)`, `cas(numero)` unique, `victimes(pair_id)`, `suivis(cas_id, date_suivi)`, `notifications(notifiable_id, read_at)`, `activity_log(causer_id, created_at)`, `users(email)` unique. Vérifier avec `EXPLAIN` (aucun `ALL` sur table > 1 000 lignes). R-P17 Sélectionner des colonnes (`select()`) dans les listes ; pas de `SELECT *` avec champs chiffrés lourds (récit) dans les listes. R-P18 Cache : `config:cache`, `route:cache`, `view:cache`, `event:cache`, `optimize` au déploiement ; cache applicatif Redis (ou `database` si pas Redis) pour KPIs, référentiels (`Cache::rememberForever` invalidé par observer), rapports 5 min. R-P19 Files d'attente pour e-mails, exports, notifications. R-P20 **OPcache** actif en prod : `opcache.enable=1`, `memory_consumption=192`, `max_accelerated_files=20000`, `validate_timestamps=0` (reset au déploiement), JIT inutile ; `realpath_cache_size=4M`. R-P21 **Compression** : Brotli (sinon gzip) sur `text/*`, `application/javascript`, `svg` ; `Cache-Control: public, max-age=31536000, immutable` sur `/build/*` ; HTTP/2 ou 3 ; `Cache-Control: no-store` sur les réponses privées. R-P22 Pas de `time()` dans les URL d'assets (leçon du legacy ganhovbg) : seul le hash Vite versionne.

## 5. Exports et rapports lourds
Exports en file avec `chunk()`/`lazy()` ; mémoire plafonnée ; lien signé. Rapports : agrégats SQL (pas de calcul PHP sur collections), vues matérialisées ou table de cache nocturne si > 100 000 cas.

## 6. Mesures (commandes)
```
npm run build && npx lhci autorun --collect.url=http://localhost:8000/ --collect.url=http://localhost:8000/connexion --collect.numberOfRuns=3
npx lighthouse http://localhost:8000/connexion --preset=desktop --only-categories=performance,accessibility,best-practices,seo --output=html --output-path=./storage/lighthouse.html
npx size-limit
php artisan about && php artisan optimize && php artisan route:list --except-vendor
php artisan tinker --execute="DB::enableQueryLog(); app(App\Livewire\Admin\Cas\Index::class)->render(); dump(count(DB::getQueryLog()));"
```
Pages privées : Lighthouse avec session (cookie injecté via Puppeteer/Playwright script ou `--extra-headers`), compte de démonstration seulement. Mesurer en build de production (`APP_ENV=production`, OPcache actif), jamais en `artisan serve` sans OPcache.

## 7. Critères d'acceptation
- [ ] Lighthouse ≥ 90 sur 100 % des pages publiques/auth (mobile) et sur 5 pages privées représentatives (tableau de bord admin, liste cas, fiche cas, formulaire cas pair, rapports).
- [ ] `preventLazyLoading` actif en test : suite verte.
- [ ] JS initial ≤ 150 Ko gz, CSS ≤ 40 Ko gz (`size-limit`).
- [ ] Aucune requête vers un domaine tiers (onglet Réseau).
- [ ] Toutes les images : WebP + dimensions + alt + title.
- [ ] Navigation interne sans requête document.
