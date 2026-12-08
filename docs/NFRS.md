# NFRS : Non-Functional Requirements Specification

Projet **besypo-laravel**. Version 1.0, 7 décembre 2026. Complète [SRS.md](SRS.md) (exigences fonctionnelles et sécurité applicative `EX-SEC-01..09`). Les constats d'audit visés sont ceux de l'audit de sécurité (`SEC-`), d'architecture (`ARC-`) et front/SEO (`FSE-`). Mesures cibles à vérifier selon [PLAN_DE_TESTS.md](PLAN_DE_TESTS.md).

## Sommaire
1. [Performance](#1-performance)
2. [Sécurité de la plateforme](#2-sécurité-de-la-plateforme)
3. [Protection des données et conformité](#3-protection-des-données-et-conformité)
4. [Accessibilité WCAG 2.2 AA](#4-accessibilité-wcag-22-aa)
5. [SEO](#5-seo)
6. [Disponibilité et résilience](#6-disponibilité-et-résilience)
7. [Sauvegarde et restauration](#7-sauvegarde-et-restauration)
8. [Journalisation et supervision](#8-journalisation-et-supervision)
9. [Scalabilité](#9-scalabilité)
10. [Compatibilité](#10-compatibilité)
11. [Maintenabilité et qualité](#11-maintenabilité-et-qualité)
12. [Design et ergonomie](#12-design-et-ergonomie)
13. [Matrice de traçabilité](#13-matrice-de-traçabilité)

Conditions de mesure : réseau « 4G rapide » simulé (1,6 Mbit/s descendant, 150 ms RTT), CPU ralenti x4 (profil mobile Lighthouse), jeu de données de volume cible (voir §9), PHP avec OPcache actif.

---

## 1. Performance

| ID | Exigence | Cible | Prio | Audit | Mesure |
|---|---|---|---|---|---|
| EX-PER-01 | Chargement de page : LCP | < 2,0 s (pages connectées après première visite < 1,2 s) | Must | FSE-P1..P6 | Lighthouse CI |
| EX-PER-02 | Scores Lighthouse (mobile) : Performance, Accessibilité, Bonnes pratiques, SEO | > 90 chacun sur pages publiques ; Perf > 90 et A11y > 95 sur les écrans clés connectés | Must | FSE | Lighthouse CI |
| EX-PER-03 | Navigation `wire:navigate` : transition perçue | < 300 ms hors temps serveur ; préchargement au survol (`wire:navigate.hover`) | Must | décision client | Test navigateur |
| EX-PER-04 | Temps de réponse serveur (p95) | Pages < 300 ms, actions Livewire < 400 ms, listes paginées < 500 ms à 10 000 cas | Must | SEC §5 performance | Journal de durées, tests de charge |
| EX-PER-05 | Aucune liste sans pagination serveur ; page 25 par défaut, max 100 | 100 % | Must | SEC §5 (find_cas sans pagination) | Test automatisé sur composants |
| EX-PER-06 | Nombre de requêtes SQL par page | ≤ 15 (liste), ≤ 25 (fiche) ; aucun N+1 | Must | SEC §5 N+1 | Test `assertQueryCount` |
| EX-PER-07 | Poids des ressources | JS initial ≤ 120 Ko gzip, CSS ≤ 40 Ko gzip, Chart.js en import dynamique, polices Montserrat variable woff2 auto-hébergées (≤ 2 sous-ensembles) | Must | FSE-P2, P3 | Budget Vite + test |
| EX-PER-08 | Cache applicatif : paramètres, rôles/permissions, agrégats du tableau de bord (60 s) | Hit rate > 90 % | Should | — | Journal |
| EX-PER-09 | Index SQL sur toute clé étrangère et filtre fréquent | 100 % (voir BASE_DE_DONNEES §6) | Must | ARC §2.3 | Revue de migrations |
| EX-PER-10 | Compression Brotli/gzip, `Cache-Control` immuable (assets hachés), images WebP/AVIF avec `width/height`, `loading=lazy` | Oui | Must | FSE-P5, S8 | Lighthouse |
| EX-PER-11 | Optimisations de production : `config:cache`, `route:cache`, `view:cache`, `event:cache`, OPcache, `composer --optimize-autoloader` | Oui | Must | — | Checklist de déploiement |
| EX-PER-12 | Pas de ressource tierce bloquante (aucune police/CDN externe) | 0 requête tierce | Must | FSE-P2, P3 | Test réseau |
| EX-PER-13 | CLS | < 0,05 ; INP < 200 ms | Should | FSE-S8 | Lighthouse |

## 2. Sécurité de la plateforme

Les exigences de sécurité applicative (`EX-SEC-01..09`) sont dans [SRS.md](SRS.md) §5.9. Exigences de plateforme :

| ID | Exigence | Prio | Audit |
|---|---|---|---|
| EX-SEC-10 | HTTPS obligatoire, redirection 301, HSTS (1 an, preload après recette), cookies `Secure` | Must | SEC-E7 |
| EX-SEC-11 | Production : `APP_ENV=production`, `APP_DEBUG=false`, `display_errors=Off`, `log_errors=On`, `expose_php=Off` | Must | SEC-E7, FSE-A8 |
| EX-SEC-12 | `.env` hors webroot, droits 600, jamais versionné ; `.env.example` sans valeur réelle ; rotation des secrets hérités (base, SMTP) avant mise en service | Must | SEC-C5 |
| EX-SEC-13 | Webroot = `public/` ; règles serveur interdisant `.env`, `storage`, `vendor`, `*.log`, `*.sql`, `*.ini`, `*.apk`, dotfiles | Must | SEC-C5, ARC-S9 |
| EX-SEC-14 | CSP stricte avec nonce (`default-src 'self'`, pas d'`unsafe-inline`/`unsafe-eval` sauf exception Livewire/Alpine documentée : build CSP d'Alpine), `frame-ancestors 'none'`, `form-action 'self'`, `base-uri 'self'`, `object-src 'none'` | Must | SEC-E6, E7 |
| EX-SEC-15 | Limitation de débit : connexion (5/min/IP + par compte), reset (3/h), demande d'accès (3/h), export (6/min), API Livewire (60/min/utilisateur) | Must | SEC-E3 |
| EX-SEC-16 | Dépendances : `composer audit` et `npm audit` en CI, échec sur vulnérabilité haute/critique ; mises à jour mensuelles | Must | SEC-F1 |
| EX-SEC-17 | Secrets de chiffrement : `APP_KEY` et clé d'empreinte (`BESYPO_HASH_KEY`) distinctes, sauvegardées séparément, rotation documentée (`php artisan besypo:rechiffrer`) | Must | R-08 |
| EX-SEC-18 | Moindre privilège BD : utilisateur applicatif sans `DROP`/`ALTER` en production (migrations avec un autre compte) ; utilisateur d'import distinct, supprimé après usage | Should | SEC-C5 |
| EX-SEC-19 | Séparation des environnements : aucune donnée réelle hors production ; seeders de démonstration uniquement en `local` | Must | RG-043 |
| EX-SEC-20 | Vérification d'intégrité des téléversements : MIME réel (`finfo`), ré-encodage des images, aucun fichier exécutable stocké sous le webroot, antivirus optionnel (ClamAV si disponible) | Must | SEC-E5 |
| EX-SEC-21 | Journal de sécurité (échecs, verrouillages, accès refusés) conservé 12 mois, alerte admin sur pics | Should | SEC-M4 |
| EX-SEC-22 | Procédure de réponse à incident et de notification de violation (APDP sous 72 h) documentée avant mise en production | Must | SEC-M5, R-01 |
| EX-SEC-23 | Tests de sécurité automatisés (autorisation, IDOR, CSRF, injection, upload, en-têtes) en CI | Must | PLAN_DE_TESTS §6 |

## 3. Protection des données et conformité

| ID | Exigence | Prio | Source |
|---|---|---|---|
| EX-CNF-10 | Registre des traitements et AIPD livrés avant la mise en production | Must | BRS §8 |
| EX-CNF-11 | Champs sensibles chiffrés au repos (liste dans BASE_DE_DONNEES §5) | Must | SEC-E4 |
| EX-CNF-12 | Minimisation : champs facultatifs par défaut, photo désactivable, orientation/identité non collectées (Q-05) | Must | RG-016 |
| EX-CNF-13 | Rétention automatisée (commande planifiée, simulation obligatoire avant exécution) | Should | RG-041 |
| EX-CNF-14 | Journal d'accès aux fiches conservé 12 mois | Must | RG-040 |
| EX-CNF-15 | Anonymisation irréversible pour les environnements de test ; jeux de test synthétiques (factories) ; aucun nom réel | Must | RG-043 |
| EX-CNF-16 | Aucun cookie non essentiel ; pas de mesure d'audience tierce ; si mesure introduite : auto-hébergée, sans identifiant, consentie | Must | RG-045, FSE-P3 |
| EX-CNF-17 | Sauvegardes chiffrées ; durée de conservation alignée sur la rétention (une donnée effacée disparaît des sauvegardes sous 35 jours) | Should | RG-041 |

## 4. Accessibilité WCAG 2.2 AA

| ID | Exigence | Audit |
|---|---|---|
| EX-ACC-01 | Conformité WCAG 2.2 niveau AA sur 100 % des écrans (public et connecté) ; déclaration d'accessibilité | FSE §2 |
| EX-ACC-02 | `lang="fr"` sur toutes les pages ; viewport sans blocage du zoom (`user-scalable` interdit) ; redimensionnement 200 % sans perte | FSE-A1, A2 |
| EX-ACC-03 | Formulaires : `label`/`for`, `autocomplete` (1.3.5), erreurs reliées (`aria-describedby`), résumé d'erreurs focalisé, pas de case pré-cochée, aide à la saisie, saisie redondante évitée (3.3.7), authentification accessible (3.3.8 : coller autorisé, gestionnaires de mot de passe) | FSE-A3 |
| EX-ACC-04 | Focus toujours visible (`:focus-visible` 3 px indigo, contraste ≥ 3:1), ordre logique, pas de piège ; focus non masqué par en-tête collant (2.4.11) | FSE-A4 |
| EX-ACC-05 | Navigation clavier complète ; menu burger en `<button aria-expanded aria-controls>` ; fermeture par Échap ; lien d'évitement ; `<main>`, `<nav aria-label>`, repères ARIA ; dialogues `<dialog>` avec focus géré | FSE-A4, A5 |
| EX-ACC-06 | Contrastes : texte ≥ 4,5:1, grand texte et composants ≥ 3:1 (palette AA de `refonte.css`)  ; information jamais portée par la seule couleur (statuts : texte + icône) | FSE-A6 |
| EX-ACC-07 | Cibles tactiles ≥ 44 px (boutons 48 px), espacement suffisant | FSE-A7 |
| EX-ACC-08 | Tableaux : `caption`, `scope`, en-têtes explicites, tri annoncé (`aria-sort`), pas de titre par ligne ; alternatives textuelles pour les graphiques | FSE-A10 |
| EX-ACC-09 | Notifications dynamiques annoncées (`aria-live="polite"`, toasts `role="status"`/`alert`) ; durée suffisante, fermables, pause au survol | décision (toasts) |
| EX-ACC-10 | Respect de `prefers-reduced-motion` et `prefers-color-scheme` ; aucune animation essentielle | FSE §5 |
| EX-ACC-11 | Titres : un `h1` par page, hiérarchie sans saut ; textes alternatifs pertinents ; libellés 100 % en français | FSE-S7, S8, A9 |
| EX-ACC-12 | Audit : axe-core automatisé en CI sur chaque écran clé + revue manuelle (clavier, lecteur d'écran NVDA/VoiceOver) avant recette | PLAN_DE_TESTS §7 |

## 5. SEO

Application privée : le SEO consiste surtout à **ne pas indexer** les zones privées et à soigner les rares pages publiques.

| ID | Exigence | Audit |
|---|---|---|
| EX-SEO-01 | `noindex,nofollow` (balise `meta robots` et en-tête `X-Robots-Tag`) sur toutes les zones privées, pages d'authentification, d'invitation, de reset, de demande d'accès, hors-ligne et d'erreur | FSE-S3 |
| EX-SEO-02 | `robots.txt` dynamique : Disallow `/app`, `/admin`, `/pair`, `/invitation`, `/mot-de-passe`, `/demande-acces` ; référence au sitemap | FSE-S1 |
| EX-SEO-03 | `sitemap.xml` limité aux pages publiques indexables (connexion si souhaité, mentions légales, confidentialité, cookies) | FSE-S1 |
| EX-SEO-04 | Gestion centralisée du `<head>` (composant) : `title` unique par page, `description`, canonical absolu sans double slash, Open Graph et Twitter `summary_large_image` avec image absolue 1200x630, `og:locale=fr_FR` ; aucun doublon d'initialisation (bug de `meta.php`) | FSE-S2, S4 |
| EX-SEO-05 | JSON-LD `Organization` sur la page de connexion et `BreadcrumbList` sur les pages légales ; pas de balisage sur les zones privées | FSE-S6 |
| EX-SEO-06 | Une `h1` par page ; maillage public minimal (pied de page unique avec lien vers le site vitrine, mentions, contact) | FSE-S7, S9 |
| EX-SEO-07 | Pages d'erreur avec vrais codes HTTP (`404` pour objet hors périmètre) | FSE-A8 |
| EX-SEO-08 | URL propres en français, sans extension `.php` ; redirections 301 des anciennes URL publiques | ARC §1 |
| EX-SEO-09 | Aucun `keywords`, aucun `Reply-to`, aucune meta dépréciée ; description alignée sur le positionnement BESYP | FSE-S5 |

## 6. Disponibilité et résilience

| ID | Exigence | Cible | Prio |
|---|---|---|---|
| EX-OPS-01 | Disponibilité mensuelle | ≥ 99,5 % hors maintenance planifiée | Should |
| EX-OPS-02 | Retry de connexion MySQL et page 503 conviviale (`Retry-After`) en cas de saturation des connexions de l'hébergeur | 3 essais, 1,5 s max | Must (R-07) |
| EX-OPS-03 | Dégradation gracieuse : l'indisponibilité de SMTP ne bloque jamais une action métier (e-mails en file, retentés) | Oui | Must |
| EX-OPS-04 | Mode maintenance (`artisan down` avec secret admin) et page dédiée | Oui | Must |
| EX-OPS-05 | Migrations sans interruption longue (< 1 min) ; stratégie « expand/contract » pour les évolutions | Oui | Should |
| EX-OPS-06 | Vérification de santé (`/sante` privée, `besypo:verifier-sante`) : BD, stockage, files, planificateur, espace disque | Oui | Should |
| EX-OPS-07 | RTO 4 h, RPO 24 h (quotidien), RPO réduit à 1 h si hébergement le permet | Cible | Should |

## 7. Sauvegarde et restauration

| ID | Exigence |
|---|---|
| EX-OPS-10 | Sauvegarde BD quotidienne (dump compressé et chiffré) et sauvegarde du disque privé ; conservation 30 jours + 12 mensuelles ; stockage hors du serveur d'application (localisation documentée, Q-09). |
| EX-OPS-11 | Clés (`APP_KEY`, clé d'empreinte) sauvegardées **séparément** des données. |
| EX-OPS-12 | Test de restauration trimestriel documenté (procédure pas à pas, durée mesurée). |
| EX-OPS-13 | Sauvegarde avant toute migration et avant tout import ; plan de retour arrière (voir PLAN_IMPLEMENTATION §Phase 10 et BASE_DE_DONNEES §10). |
| EX-OPS-14 | Aucune sauvegarde ni dump n'est committé ; le dump legacy n'est jamais stocké dans le dépôt. |

## 8. Journalisation et supervision

| ID | Exigence |
|---|---|
| EX-OPS-20 | Journaux applicatifs dans `storage/logs` (hors webroot), format JSON, rotation quotidienne, 30 jours ; niveau `warning` en production. |
| EX-OPS-21 | Aucune donnée personnelle, aucun jeton, mot de passe ou récit dans les journaux techniques (masquage systématique). |
| EX-OPS-22 | Journal d'audit métier = activitylog (voir EX-JRN) ; journal d'e-mails (statut d'envoi, sans corps). |
| EX-OPS-23 | Supervision : disponibilité (sonde externe), erreurs 5xx, file d'attente, espace disque ; alertes par e-mail à l'exploitant. |
| EX-OPS-24 | Suivi d'erreurs applicatif (Sentry auto-hébergé ou équivalent, données masquées) : optionnel, décision à documenter. |
| EX-OPS-25 | Chaque erreur 500 affiche une référence corrélée au journal. |

## 9. Scalabilité

Volumes cibles à 3 ans (hypothèses à confirmer par le dump) : 50 pairs, 20 000 victimes, 50 000 cas, 500 000 suivis, 1 million de messages, 100 utilisateurs simultanés.

| ID | Exigence |
|---|---|
| EX-PER-20 | Tenue de charge : 100 utilisateurs simultanés avec p95 < 500 ms sur parcours de lecture, sur matériel mutualisé de référence. |
| EX-PER-21 | Requêtes d'agrégat indexées et mises en cache ; vues matérialisées (table de synthèse mensuelle) si nécessaire en phase 8. |
| EX-PER-22 | Messages : pagination par curseur ; archivage des conversations anciennes. |
| EX-PER-23 | Architecture sans état (sessions en base ou fichiers partagés) : horizontalisable ; files en base évolutives vers Redis sans changement de code applicatif. |
| EX-PER-24 | Import : traitement par lots (500 lignes), mémoire bornée (< 256 Mo), reprise après interruption. |

## 10. Compatibilité

| Élément | Exigence |
|---|---|
| Navigateurs | Chrome, Edge, Firefox, Safari : 2 dernières versions majeures ; Chrome Android, Safari iOS ≥ 16 ; dégradation propre sans `wire:navigate` (liens classiques) |
| Écrans | 360, 390, 768, 1024, 1440 px sans débordement horizontal ; mobile d'abord |
| Réseau | Fonctionnement en 3G lente acceptable (indicateurs de chargement, actions idempotentes) |
| Serveur | PHP 8.3 (extensions : intl, mbstring, pdo_mysql, gd/imagick, zip, bcmath, fileinfo, openssl, sodium), MySQL 8.0+ (utf8mb4), Node ≥ 20 pour le build uniquement (pas de Node en production) |
| Impression/PDF | Rapports imprimables (feuille de style `print`), PDF par DomPDF |
| JavaScript désactivé | Pages publiques et connexion fonctionnelles ; l'application connectée requiert JavaScript (Livewire), message `noscript` explicite |

## 11. Maintenabilité et qualité

| ID | Exigence |
|---|---|
| EX-QUA-01 | Couverture de tests > 80 % du code applicatif et 100 % des Policies et Actions de sécurité ; tests de parité des rapports. |
| EX-QUA-02 | Analyse statique : Larastan niveau 8 sans erreur ; Laravel Pint (style) ; ESLint/Prettier pour JS ; Stylelint/Tailwind. |
| EX-QUA-03 | CI : lint, analyse statique, tests, audit des dépendances, scan de secrets, build Vite, budgets de performance, axe-core (voir STANDARDS_DEVELOPPEMENT). |
| EX-QUA-04 | Tests d'architecture (`arch()`) garantissant la règle de dépendance des couches. |
| EX-QUA-05 | Documentation à jour : décisions (ADR), `README`, runbook d'exploitation, procédure de déploiement et de retour arrière. |
| EX-QUA-06 | Complexité : méthodes ≤ 30 lignes, classes ≤ 300 lignes, composants Livewire sans logique métier. |
| EX-QUA-07 | Dépendances verrouillées (`composer.lock`, `package-lock.json`) ; versions majeures mises à jour par ADR. |
| EX-QUA-08 | Zéro avertissement PHP/Livewire dans les journaux au cours de la recette (le legacy générait ~150 000 lignes de warnings : SEC §7). |
| EX-QUA-09 | Internationalisation prête : toutes les chaînes via `__()` (français par défaut). |

## 12. Design et ergonomie

| ID | Exigence | Audit |
|---|---|---|
| EX-UX-01 | Tokens du design system `besyp-refonte/assets/css/refonte.css` mappés dans `tailwind.config.js` (couleurs, rayons 28 px, ombre, Montserrat), boutons pilule 48 px, champs 48 px, statuts AA. Détail : `UI_UX_DESIGN_SYSTEM.md`. | FSE §5 |
| EX-UX-02 | Un seul thème pour public, admin et pair (le legacy en avait trois) ; composants Blade partagés (`x-button`, `x-input`, `x-table`, `x-badge`, `x-dialog`, `x-kpi`). | ARC §4 |
| EX-UX-03 | Feedback systématique : toast de succès/erreur, états de chargement, états vides, confirmation des actions destructrices (SweetAlert2). Voir `TOAST.md`. | — |
| EX-UX-04 | Actions fréquentes à ≤ 2 clics ; déclaration d'un cas < 3 min sur mobile. | PRD KPI |
| EX-UX-05 | Discrétion : option « masquer l'écran » (raccourci/Échap + bouton) pour protéger l'écran d'un pair en situation de terrain ; aucune notification affichant des détails sur l'écran verrouillé. À valider (Q-13 ci-dessous). | SEC §0 contexte |

Question ouverte complémentaire : Q-13, l'option de masquage rapide de l'écran (sans équivalent d'urgence) est-elle souhaitée par BESYP pour les pairs sur le terrain.

## 13. Matrice de traçabilité

| Exigence | Audit | Document de test |
|---|---|---|
| EX-PER-01..13, 20..24 | FSE-P1..P6, SEC §5 (performance) | PLAN_DE_TESTS §7 (performance) |
| EX-SEC-10..23 | SEC-C5, E5, E7, F1, M4, M5 ; ARC-S9 | PLAN_DE_TESTS §6 |
| EX-CNF-10..17 | SEC-M5, SEC-E4 | PLAN_DE_TESTS §6, §10 |
| EX-ACC-01..12 | FSE-A1..A10, F3 | PLAN_DE_TESTS §7 (accessibilité) |
| EX-SEO-01..09 | FSE-S1..S10 | PLAN_DE_TESTS §7 |
| EX-OPS-01..25 | SEC §5, ARC §1 | Recette d'exploitation (PLAN_IMPLEMENTATION phase 11) |
| EX-QUA-01..09 | SEC §5 (tests, doc), ARC §5 | CI |
| EX-UX-01..05 | FSE §5, A9 | UAT |
