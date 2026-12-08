# Sanity check complet avant livraison

À exécuter avant chaque mise en recette et avant la production. Cocher chaque ligne ; une case non cochée bloque la livraison. Commandes depuis la racine `besypo-laravel`, environnement de **production simulée** (`APP_ENV=production`, `APP_DEBUG=false`, build Vite).

## 0. Préparation
```
composer install --no-dev --optimize-autoloader && npm ci && npm run build
php artisan migrate --force --pretend      # revue avant exécution
php artisan optimize
```

## 1. Fonctionnel
- [ ] Parcours pair complet : inscription 3 étapes -> e-mail -> approbation admin -> connexion -> ajout victime -> déclaration cas (consentement) -> suivi -> clôture. `php artisan test --filter=Parcours`
- [ ] Parcours admin : création pair, approbation/refus, attribution de cas, rapports, export, suppression logique + restauration.
- [ ] Les 6 rapports donnent les mêmes chiffres que le legacy sur le jeu importé (test de parité).
- [ ] Chaque KPI = nombre de la liste filtrée associée (PAGES_KPIS §6).
- [ ] Chaque page legacy de ARCHITECTURE_DES_PROCESSUS a sa cible ou une justification de suppression.
- [ ] Numéros de cas uniques (test de concurrence 20 déclarations parallèles).
- [ ] Validation : champs obligatoires, unicités, messages en français.
- [ ] États vide/chargement/erreur présents sur chaque page liste.
- [ ] `php artisan test` : 100 % vert ; couverture ≥ 70 % globale, ≥ 90 % sur Policies et services (`--coverage --min=70`).

## 2. Sécurité
- [ ] `composer audit` et `npm audit --omit=dev` : aucune vulnérabilité haute/critique.
- [ ] `gitleaks detect --no-git -s .` : aucun secret. `.env` absent du dépôt ; `.env.example` sans valeur réelle.
- [ ] `APP_DEBUG=false`, `APP_ENV=production`, `APP_KEY` définie.
- [ ] Tests d'autorisation matrice ROLES_ET_PERMISSIONS (anonyme, pair A/B, admin, super admin) verts.
- [ ] IDOR : `php artisan test --filter=Idor` vert (404 hors portée).
- [ ] CSRF : POST sans jeton -> 419. Aucune écriture en GET : `php artisan route:list --method=GET --json` ne contient aucune action `delete|destroy|supprimer|change`.
- [ ] En-têtes : `curl -sI https://HOTE/connexion` contient HSTS, CSP, nosniff, Referrer-Policy, Permissions-Policy ; réponses privées `Cache-Control: no-store`.
- [ ] Cookies : `Set-Cookie` avec `HttpOnly; Secure; SameSite=Lax`.
- [ ] Fichiers exposés : `for p in .env storage/logs/laravel.log composer.json vendor/autoload.php error_log php.ini; do curl -s -o /dev/null -w "%{http_code} $p\n" https://HOTE/$p; done` -> 403/404 uniquement.
- [ ] Throttle : 6e tentative de connexion -> 429 ; reset sur e-mail inconnu = même réponse que connu.
- [ ] 2FA obligatoire admin ; sessions : timeout/verrouillage testés.
- [ ] Uploads : `.php` renommé `.jpg` refusé ; EXIF supprimé ; stockage privé.
- [ ] `grep -rn "{!!" resources/views` : chaque occurrence justifiée et purifiée. `grep -rnE "DB::raw|whereRaw|selectRaw" app` relu.
- [ ] Secrets legacy (BD, SMTP) **tournés** ; confirmation écrite.

## 3. SEO
- [ ] Pages publiques : `<title>` unique, `meta description`, `canonical`, `lang="fr"`, Open Graph, `index,follow`.
- [ ] Zones privées et auth : `meta robots noindex,nofollow` **et** `X-Robots-Tag` ; `robots.txt` : `Disallow: /admin /pair /profil /notifications` ; `sitemap.xml` ne liste que les pages publiques.
- [ ] `curl -sI https://HOTE/admin/tableau-de-bord | grep -i x-robots` -> `noindex`.
- [ ] Pages 404/500 renvoient le vrai code HTTP.
- [ ] Données structurées Organization sur l'accueil ; fil d'Ariane public si présent.
- [ ] Lighthouse SEO ≥ 90 sur les pages publiques.

## 4. Accessibilité (WCAG 2.2 AA)
- [ ] `npx playwright test a11y` (axe-core) : 0 violation sérieuse/critique, clair et nuit, sur toutes les pages.
- [ ] Un `h1` par page, hiérarchie h1-h4 sans saut (`npx pa11y-ci`).
- [ ] Toute `<img>` a `alt` ET `title` : 
  `grep -rnE "<img(?![^>]*alt=)" -P resources/views` et `grep -rnE "<img(?![^>]*title=)" -P resources/views` -> 0 ; test DOM sur pages rendues.
- [ ] Clavier : lien d'évitement, focus visible, aucun piège, modales Échap, focus rendu.
- [ ] Lecteur d'écran (NVDA ou VoiceOver) : connexion, déclaration d'un cas, toast, suppression.
- [ ] Contrastes ≥ 4,5:1 (texte), 3:1 (UI), vérifiés.
- [ ] Zoom 200 %, texte 200 %, reflow 320 px ; `prefers-reduced-motion` respecté.
- [ ] Cibles tactiles ≥ 24 px (visée 44).

## 5. Performance
- [ ] `npx lhci autorun` : Performance ≥ 90 mobile, LCP ≤ 2,0 s, CLS ≤ 0,05, TBT ≤ 200 ms.
- [ ] `npx size-limit` : JS ≤ 150 Ko gz, CSS ≤ 40 Ko gz.
- [ ] 0 N+1 : suite avec `Model::preventLazyLoading()` verte ; ≤ 15 requêtes SQL par page type.
- [ ] `EXPLAIN` des 10 requêtes principales : pas de `type=ALL` sur grosses tables.
- [ ] Brotli/gzip actifs : `curl -sI -H "Accept-Encoding: br" https://HOTE/build/assets/app-*.js | grep -i content-encoding`.
- [ ] `/build/*` : `Cache-Control: immutable`, max-age 1 an. OPcache actif (`php -i | grep opcache.enable`).
- [ ] Aucune requête vers un domaine tiers.
- [ ] Toutes les images WebP, dimensionnées, lazy hors LCP.

## 6. Responsive
- [ ] `npx playwright test --project=mobile-390 --project=tablet-768 --project=laptop-1024 --project=desktop-1440` : 0 débordement horizontal, captures conformes.
- [ ] Burger, offcanvas, accordéons, tables en cartes, formulaires 1 colonne à 390 px.
- [ ] Paysage 844x390 et 320 px vérifiés à la main.

## 7. Liens et navigation
- [ ] `php artisan route:list` : aucune route orpheline ; chaque entrée de menu mène à un 200 (test de crawl authentifié par rôle).
- [ ] Crawler de liens (ex. `npx broken-link-checker https://HOTE --recursive`) : 0 lien cassé public ; script maison pour pages privées (comptes de démonstration).
- [ ] Anciennes URL legacy redirigées en 301 (ou 404 assumé pour `/admin/register`).
- [ ] `wire:navigate` : aucun rechargement complet entre pages internes ; Retour/Avance cohérents ; état de liste dans l'URL.
- [ ] Aucun `href="#"`, aucun lien `target=_blank` sans `rel="noopener noreferrer"`.

## 8. JavaScript
- [ ] Console navigateur : 0 erreur, 0 warning sur toutes les pages (Playwright `page.on('console')`).
- [ ] Aucun `alert()`/`confirm()`/`console.log` : `grep -rnE "alert\(|confirm\(|console\.log" resources/js resources/views`.
- [ ] Scripts de page compatibles `wire:navigate` (pas de `DOMContentLoaded`) ; pas de double chargement d'Alpine.
- [ ] CSP : aucune violation dans la console.
- [ ] Toasts : types, durées, `role` corrects (TOAST §6).

## 9. Données
- [ ] Import legacy : comptages par table identiques (admin -> users, profile -> victimes, cas, suivicas -> suivis…) ; rapport d'écarts à zéro ou justifié.
- [ ] Contraintes : FK en place, unicités, aucun orphelin : requêtes de contrôle fournies dans PLAN_DE_TESTS.
- [ ] Mots de passe bcrypt importés valides ; jetons legacy non importés ; `sms_code` non importé.
- [ ] Champs sensibles chiffrés en base (`SELECT recit FROM cas LIMIT 1` illisible).
- [ ] Sauvegarde BD testée et **restauration** testée.
- [ ] Aucune donnée réelle dans les environnements de dev/test/recette ; seeders de démonstration fictifs.
- [ ] Fuseau horaire `Africa/Porto-Novo` (à confirmer), locale `fr`.

## 10. Secrets et configuration
- [ ] `git ls-files | grep -E "\.env$|\.sql$|error_log|php\.ini|\.user\.ini|\.apk$"` : vide.
- [ ] `.gitignore` couvre `.env`, `storage/*.key`, `*.sql`, logs, dumps.
- [ ] Aucun mot de passe/jeton dans `config/*.php` (valeurs via `env()`), pas d'`env()` hors config.
- [ ] Logs : rotation quotidienne, hors webroot, aucun contenu métier (échantillon relu).
- [ ] Webroot = `public/` ; permissions `storage/` et `bootstrap/cache` minimales.

## 11. Exploitation
- [ ] Tâches planifiées (`schedule:run` cron) : purge notifications, corbeille, résumé quotidien.
- [ ] Worker de file supervisé (Supervisor/systemd), `queue:failed` vide.
- [ ] Page 503 (maintenance) et pages d'erreur personnalisées.
- [ ] Procédure de retour arrière documentée (dépôt + sauvegarde BD).
