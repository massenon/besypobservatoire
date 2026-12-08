# PLAN_DE_TESTS

Projet **besypo-laravel**. Version 1.0, 7 décembre 2026. Stratégie, jeux de données, UAT, critères d'acceptation et cas de test critiques issus des audits. Références : [SRS.md](SRS.md), [NFRS.md](NFRS.md), [FRS.md](FRS.md), [BASE_DE_DONNEES.md](BASE_DE_DONNEES.md), [PLAN_IMPLEMENTATION.md](PLAN_IMPLEMENTATION.md).

## Sommaire
1. [Objectifs et principes](#1-objectifs-et-principes)
2. [Pyramide et outils](#2-pyramide-et-outils)
3. [Tests unitaires et d'architecture](#3-tests-unitaires-et-darchitecture)
4. [Tests fonctionnels (HTTP)](#4-tests-fonctionnels-http)
5. [Tests Livewire](#5-tests-livewire)
6. [Tests de sécurité](#6-tests-de-sécurité)
7. [Tests navigateur, accessibilité, performance, SEO](#7-tests-navigateur-accessibilité-performance-seo)
8. [Parité des rapports legacy](#8-parité-des-rapports-legacy)
9. [Jeux de données](#9-jeux-de-données)
10. [Tests d'import](#10-tests-dimport)
11. [UAT](#11-uat)
12. [Critères d'acceptation et de sortie](#12-critères-dacceptation-et-de-sortie)
13. [Matrice de traçabilité](#13-matrice-de-traçabilité)

## 1. Objectifs et principes

- Démontrer que chaque constat critique/élevé de l'audit est **corrigé et ne peut régresser** (un test par constat).
- Aucun test n'utilise de donnée réelle ; tout passe par des factories et un jeu synthétique.
- Les tests de sécurité d'autorisation sont **obligatoires pour chaque Policy et chaque route**.
- Tests exécutés en CI locale à chaque commit (rapides) et en version complète avant chaque jalon.
- Environnement de test : base MySQL 8 dédiée (pas SQLite, à cause des CHECK, ENUM et collations), `APP_ENV=testing`, e-mails en `array`, stockage `Storage::fake('prive')`.
- Outils : Pest sur PHPUnit, plugin Livewire de Pest, `arch()`, Larastan, Pint, axe-core (via Playwright ou Laravel Dusk selon disponibilité ; choix tranché en phase 0), Lighthouse CI, `composer audit`/`npm audit`.

## 2. Pyramide et outils

| Niveau | Part visée | Outil | Exécution |
|---|---|---|---|
| Unitaires (domaine, services purs) | ~40 % | Pest | Chaque commit |
| Fonctionnels HTTP (routes, Policies, middleware) | ~30 % | Pest `Feature` | Chaque commit |
| Livewire (composants) | ~20 % | Pest + Livewire testing | Chaque commit |
| Navigateur (parcours clés, PWA, a11y) | ~8 % | Playwright/Dusk + axe-core | Avant jalon |
| Performance, charge, sécurité outillée | ~2 % | Lighthouse CI, k6/ab, analyseurs | Avant jalon |

## 3. Tests unitaires et d'architecture

| ID | Sujet | Vérification |
|---|---|---|
| TU-01 | `TransitionsStatutCas` | Toutes transitions valides/invalides (RG-022), réouverture réservée admin |
| TU-02 | `NumeroCasGenerator` | Format `CAS-AAAA-NNNNN`, séquence par année, reprise après erreur |
| TU-03 | `NumeroCas`/codes victime (objets-valeur) | Format, comparaison |
| TU-04 | `ChiffrementIndexeur` | Empreinte stable, normalisation (casse, accents), clé distincte d'`APP_KEY` |
| TU-05 | Normalisation téléphone | E.164, +229 par défaut, invalides |
| TU-06 | Règles de consentement | Refus sans consentement, versionnement |
| TU-07 | Seuil de confidentialité | Masquage des effectifs < seuil pour non-admin |
| TU-08 | Calcul de rétention | `retention_jusqua` selon clôture/réouverture |
| TU-09 | Mappers d'import | Chaque règle de BASE_DE_DONNEES §10.3 (cas nominal, valeur vide, invalide) |
| TU-10 | Décodage d'entités (double échappement du legacy) | Une passe, pas de balises résiduelles |
| TU-11 | Anonymisation | Déterminisme par graine, conservation des champs statistiques |
| ARCH-01 | Couche Domain | N'utilise ni Eloquent, ni Illuminate\Http, ni Livewire, ni façades |
| ARCH-02 | Livewire | Aucune requête SQL brute, aucun `DB::`, pas de règle métier (appelle des Actions) |
| ARCH-03 | Models | N'appellent pas Livewire ni Http |
| ARCH-04 | Contrôleurs | Aucune écriture directe en base |
| ARCH-05 | Sécurité statique | Aucun `{!! !!}` sur variable utilisateur dans les vues ; aucun `DB::raw` avec variable ; aucun `extract(`; aucune route destructrice en GET |
| ARCH-06 | Dépôt | Aucun fichier `*.sql`, `.env`, `error_log` suivi |

## 4. Tests fonctionnels (HTTP)

Chaque module : cas nominal, validation (champs obligatoires, bornes, unicité), autorisation (anonyme, pair, autre pair, admin), journalisation, messages en français.

| ID | Module | Cas principaux |
|---|---|---|
| TF-AUT | Authentification | Connexion nominale ; régénération de session ; compte `en_attente`/`suspendu` refusé ; 2FA obligatoire admin ; limitation de tentatives ; reset complet ; invitation à usage unique ; expiration d'inactivité |
| TF-REF | Référentiels | CRUD, unicité insensible à la casse, suppression refusée si utilisé, désactivation |
| TF-PAI | Pairs | Invitation, approbation, suspension, archivage bloqué, réaffectation atomique |
| TF-VIC | Victimes | Création avec consentement, refus sans, doublon (avertissement), périmètre, suppression logique avec motif, restauration |
| TF-CAS | Cas | Création atomique (victime + cas), numéro unique, transitions, suivis append-only, masquage admin, corbeille |
| TF-CHT | Chat | Participants, non-participant 404, accusé de lecture, non-lus agrégés |
| TF-RAP | Rapports | Chacun des 6 rapports, filtres, périmètre pair, export journalisé, confirmation de mot de passe |
| TF-PAR | Paramètres | Accès admin seul, journalisation, effet sans redéploiement |
| TF-JRN | Journal | Écritures et accès journalisés, pas de donnée sensible en clair dans les propriétés |
| TF-DRT | Droits | Délai, anonymisation irréversible, preuve |
| TF-PWA | PWA/SEO | Manifest valide, `robots.txt`, `sitemap.xml`, `noindex` en-tête et balise sur toutes les zones privées |
| TF-ERR | Erreurs | 403/404/419/429/500/503 en français, sans trace |

## 5. Tests Livewire

| ID | Sujet | Vérification |
|---|---|---|
| TL-01 | Table générique | Pagination serveur (25 par défaut, max 100), tri, recherche (délai), état vide, aucun chargement complet de table |
| TL-02 | Formulaires | Validation en direct, erreurs sous les champs, anti double soumission |
| TL-03 | Assistant de déclaration | Navigation entre étapes, conservation des valeurs en cas d'erreur, atomicité |
| TL-04 | Autorisation | Chaque composant appelle `authorize` ; ID forgé dans le payload Livewire (propriété publique modifiée) est rejeté |
| TL-05 | Propriétés publiques | Aucune donnée sensible exposée dans l'état hydraté côté client (propriétés verrouillées, identifiants ULID seulement) |
| TL-06 | Toasts | Événement émis avec type/message attendus après chaque action |
| TL-07 | N+1 | `assertQueryCount` sur les listes et fiches (≤ seuils NFRS) |
| TL-08 | Poll du chat | Rafraîchissement sans fuite de messages d'autres conversations |
| TL-09 | Navigation | Les liens internes portent `wire:navigate` ; dégradation sans JavaScript sur pages publiques |

## 6. Tests de sécurité

Chaque cas porte l'identifiant `TS-nn`, le constat d'audit visé et un résultat attendu **bloquant** (échec = pas de jalon).

| ID | Constat | Scénario | Résultat attendu |
|---|---|---|---|
| TS-01 | SEC-C1 / ARC-S1 : suppression anonyme et promotion par GET | Requêtes anonymes en GET/POST/DELETE sur toutes les routes de suppression ou de changement de rôle (`/admin/pairs/{id}`, victimes, cas, référentiels), y compris avec les anciens noms (`delete_victime`, `change_pair`) | Anonyme : redirection connexion (302) ou 401/403 ; anciens scripts : 404 ; GET destructif : 405 ; aucune ligne modifiée. Scan automatique de toutes les routes : toute méthode non sûre exige `auth` + CSRF |
| TS-01b | SEC-C1 : injection SQL | Valeurs `0 OR 1=1`, `' OR '1'='1`, `1; DROP TABLE` dans chaque paramètre d'URL, de recherche et de formulaire | Validation refusée ou résultat vide ; aucune ligne affectée ; requêtes paramétrées (revue statique ARCH-05) |
| TS-02 | SEC-C4 / ARC-S5 : IDOR victimes et cas | Pair A, pair B, admin. B demande la victime/le cas/la pièce jointe/le suivi/la conversation de A par ULID connu ; énumération d'identifiants numériques ; ID forgé dans une action Livewire | 404 pour B (pas 403 qui révèle l'existence) ; admin 200 ; listes de B ne contiennent jamais d'élément de A ; journal de sécurité enregistre la tentative ; pour chaque ressource et chaque verbe |
| TS-03 | SEC-C2 / ARC-S2 : reset de mot de passe | (a) E-mail existant : pas de jeton dans la réponse ni de redirection vers la réinitialisation ; (b) e-mail inexistant : même message, même temps de réponse (± tolérance) ; (c) jeton rejoué, expiré (61 min), d'un autre compte ; (d) jeton hérité du legacy (`sha1(...)`) ; (e) 4e demande/heure | (a) message neutre, e-mail envoyé ; (b) identique ; (c) refusé « lien expiré ou déjà utilisé » ; (d) refusé ; (e) 429. Après reset réussi : autres sessions invalidées |
| TS-04 | SEC-C3 / ARC-S3 / SEC-M7 : inscription ouverte et élévation | (a) Aucune route d'inscription ne crée de session ; (b) la demande d'accès crée un compte `en_attente` sans mot de passe utilisable ; (c) compte sans rôle ou `en_attente` ne peut pas se connecter ; (d) pair en `/admin/*` ; (e) compte admin sur l'ancien login pair ; (f) tentative d'auto-attribution de rôle par payload (`role`, `statut`) dans les formulaires de profil | (a)(c) refus ; (b) vérifié en base ; (d) 403 ; (e) pas de double login : un seul formulaire, rôle côté serveur ; (f) champs ignorés (mass assignment protégé) |
| TS-05 | SEC-C5 / ARC-S9 : fichiers exposés | Requêtes HTTP sur `/.env`, `/error_log`, `/pair/error_log`, `/php.ini`, `/.user.ini`, `/config/database.php`, `/base.apk`, `/storage/logs/laravel.log`, `/storage/app/private/...`, `/vendor/...`, `/composer.json`, `/.git/config`, `/database/...`, `/*.sql` ; fichiers uploadés par URL directe | 404/403 pour toutes ; seul `public/` servi ; `APP_DEBUG=false` : une exception ne révèle ni chemin ni requête SQL ; aucun fichier de victime accessible sans session autorisée ; analyse du dépôt : aucun secret, aucun log, aucun dump |
| TS-06 | SEC-E3 : sessions et force brute | Session fixation (identifiant avant/après connexion), cookies (`HttpOnly`, `Secure`, `SameSite`), 6 échecs, inactivité, déconnexion puis rejeu du cookie | Identifiant régénéré ; drapeaux présents ; 6e tentative bloquée (message MSG-AUT-03) ; session expirée refusée ; cookie rejoué refusé |
| TS-07 | SEC-E5 : téléversements | `.php`, `.phtml`, `.php.jpg`, `.jpg` contenant du PHP (polyglotte), SVG avec script, fichier > 5 Mo, MIME falsifié, nom avec `../` | Refus ou ré-encodage neutralisant ; jamais stocké sous le webroot ; nom généré ; téléchargement uniquement par contrôleur autorisé |
| TS-08 | SEC-M5 : consentement | Enregistrement sans case, avec case, case pré-cochée par paramètre | Refus sans consentement ; ligne `consentements` avec version/date/auteur ; la case n'est jamais pré-cochée |
| TS-09 | SEC-E2 : CSRF | Requêtes POST/PATCH/DELETE sans jeton ou avec jeton d'une autre session ; actions Livewire sans en-tête valide | 419 |
| TS-10 | SEC-E6 : XSS | Charges `<script>`, `"><img onerror>`, `javascript:` dans nom, adresse, récit, message, libellés de référentiels, paramètres, nom de fichier ; rendu côté admin, journal, e-mails, PDF, export Excel (injection de formule `=cmd`) | Échappé partout ; CSP bloque l'inline non noncé ; formules préfixées dans les exports ; aucune exécution en navigateur (test e2e) |
| TS-11 | SEC-E7 : en-têtes | HSTS, CSP (nonce), `X-Content-Type-Options`, `frame-ancestors`, `Referrer-Policy`, `Permissions-Policy`, `X-Robots-Tag` sur zones privées | Tous présents ; scan Mozilla Observatory/équivalent ≥ A |
| TS-12 | SEC-E4 / SEC-M6 : données et chat | Lecture des messages d'une conversation tierce, URL signée expirée, URL signée d'un autre utilisateur, e-mails de notification | 404/403 ; aucune donnée de victime dans les e-mails (contenu inspecté) ; champs sensibles illisibles en base (requête SQL directe) |
| TS-13 | SEC-M1 | Redirection `?redirect=https://externe` après connexion | Ignorée, redirection interne |
| TS-14 | SEC-M8 | Service worker | Aucune page privée en cache ; cache vidé à la déconnexion |
| TS-15 | SEC-M4 / EX-JRN | Journal | Chaque Action écrit une entrée ; consultation d'une fiche écrit un accès ; propriétés sans valeur sensible ; journal non modifiable depuis l'interface |
| TS-16 | RG-043 | Import et seeders | `DemoSeeder` refuse `APP_ENV≠local` ; import refuse sans `--anonymize` hors production |

Outillage complémentaire : analyse statique (Larastan, règles de sécurité), `composer audit`/`npm audit`, scan de secrets sur le dépôt, scanner dynamique (ZAP en mode passif et actif sur environnement de test), revue manuelle de sécurité en phase 11 (liste de contrôle OWASP ASVS niveau 2, adaptée).

## 7. Tests navigateur, accessibilité, performance, SEO

### Navigateur (parcours e2e)
PC-01 à PC-09 du [PRD.md](PRD.md) : première connexion et 2FA, demande d'accès, déclaration d'un cas (nouvelle et existante), suivi et clôture, supervision, rapport mensuel, droit d'accès, reset de mot de passe. Navigateurs : Chromium, Firefox, WebKit ; viewports 390, 768, 1024, 1440.

### Accessibilité (WCAG 2.2 AA)
- axe-core automatisé sur chaque écran clé (zéro violation sérieuse/critique) en clair et en nuit.
- Audit manuel avant recette : clavier seul, lecteur d'écran (NVDA + Firefox, VoiceOver + Safari), zoom 200 %, `prefers-reduced-motion`, contrastes mesurés sur rendu (le legacy n'avait que des contrastes lus dans le CSS).
- Critères : FSE-A1..A10 vérifiés un par un (langue, zoom, labels, focus, burger, contrastes, tableaux).

### Performance
- Lighthouse CI mobile : Perf, A11y, Bonnes pratiques, SEO > 90 (pages publiques) ; Perf > 90 et A11y > 95 (écrans clés connectés) ; budgets : JS initial ≤ 120 Ko gzip, CSS ≤ 40 Ko gzip, LCP < 2 s, CLS < 0,05.
- Tests de requêtes : nombre de requêtes SQL par page, absence de N+1 sur jeu volumineux (10 000 cas, 20 000 victimes).
- Charge : 100 utilisateurs simultanés, p95 < 500 ms en lecture ; exports de 50 000 lignes sans dépassement mémoire.

### SEO
`noindex` partout en privé (balise + en-tête), `robots.txt` et `sitemap.xml` conformes, canonical absolu sans double slash, pas de `meta keywords`, JSON-LD valide, `lang="fr"`, codes HTTP corrects (FSE-S1..S10).

### PWA
Manifest valide, installabilité, hors-ligne = page dédiée, aucun cache de page privée, vidage à la déconnexion.

## 8. Parité des rapports legacy

Les six rapports du legacy sont la « vérité métier » (audit d'architecture §3.2) mais contiennent des défauts (mois sans année, variables indéfinies). La parité vise des **résultats équivalents sur les mêmes données**, avec écarts documentés.

| Legacy | Rapport Laravel | Dimension comparée |
|---|---|---|
| `rapport.php` | Mois et sexe | Victimes/cas par mois et par sexe |
| `rapport_pair.php` | Par pair | Victimes et cas par pair |
| `rapport_type_violence.php` | Types de violence | Cas par type |
| `rapport_category.php` | Catégories | Cas par catégorie |
| `rapport_type_service.php` | Types de service | Cas par service |
| `rapport_general.php` | Général | Totaux |

Méthode :
1. Construire un **jeu de référence synthétique** (voir §9) chargé à la fois dans un schéma de type legacy (reconstitué à partir des colonnes déduites du code) et, via la commande d'import, dans la base cible.
2. Exécuter les requêtes SQL du legacy (reprises telles quelles dans un test d'oracle) et les rapports Laravel ; comparer cellule par cellule.
3. Écarts **attendus et documentés** : cas non importés (victime introuvable), doublons de référentiels fusionnés, mois regroupés par année (le legacy les mélangeait), `type_service` à valeurs multiples, cas supprimés logiquement. Chaque écart est rattaché à une anomalie d'import ou à une règle de gestion, validé par le client (R-04).
4. À la réception du dump réel : même comparaison sur la base anonymisée (rapport de parité de BASE_DE_DONNEES §10.6) ; 0 écart non expliqué requis pour la recette.
5. Les tests de parité vivent dans `tests/Parity` et sont exécutés avant chaque jalon à partir de J4.

## 9. Jeux de données

| Jeu | Contenu | Usage | Contrainte |
|---|---|---|---|
| Factories | Users (admin/pair), Victimes, Cas, Suivis, Messages, Consentements | Tests unitaires, fonctionnels, Livewire | Noms fictifs fr_FR, e-mails `.invalid`, téléphones fictifs |
| Jeu « périmètre » | 3 pairs (A, B, C), 1 admin, 10 victimes réparties, 25 cas, suivis, messages | TS-02, TF-VIC, TF-CAS | Reproductible par graine |
| Jeu « volume » | 20 000 victimes, 50 000 cas, 500 000 suivis, 200 000 messages | Performance, N+1, exports | Généré par commande en environnement de test, jamais committé |
| Jeu « parité » | Dump synthétique au format legacy, avec cas limites : orphelins, doublons de référentiels, `number_cas` en double, dates invalides, `type_admin` vide/guest, entités HTML doubles, chat à ids mélangés | Tests d'import et de parité | Généré par script de test à partir des colonnes déduites du code legacy ; jamais de donnée réelle |
| Jeu « sécurité » | Chaînes d'attaque (XSS, SQL, noms de fichiers piégés, formules) | TS-01b, TS-07, TS-10 | Fichiers générés à l'exécution |
| Jeu de démonstration | Comptes et dossiers synthétiques | UAT, démonstrations | `local` uniquement, `DemoSeeder` |

Règle : aucune donnée issue du dump réel n'entre dans les tests ; si un test doit s'exécuter sur le dump réel (recette d'import), il le fait sur l'environnement du client, après anonymisation, avec rapport.

## 10. Tests d'import

| ID | Vérification |
|---|---|
| TI-01 | `--dry-run` n'écrit rien (comptage avant/après) |
| TI-02 | Idempotence : deux exécutions = même état, aucun doublon, mêmes numéros de cas |
| TI-03 | Parité de comptes : `lus = importés + ignorés + erreurs` pour chaque table |
| TI-04 | Chaque cas d'erreur de BASE_DE_DONNEES §10.4 produit l'anomalie attendue sans interrompre l'import |
| TI-05 | Hashes de mots de passe et `sms_code` jamais importés ; comptes `type_admin` vide archivés et sans rôle ; aucun admin créé sans `--admin-emails` |
| TI-06 | Anonymisation : aucun nom/e-mail/téléphone du jeu source retrouvé dans la base cible ; champs statistiques conservés ; déterminisme |
| TI-07 | Refus sans `--anonymize` hors production |
| TI-08 | Rollback : retour à l'état antérieur (comptage, clés orphelines nulles, fichiers supprimés) |
| TI-09 | Reprise après interruption au milieu d'un lot |
| TI-10 | Tolérance aux colonnes absentes et aux encodages `latin1` |
| TI-11 | Mémoire bornée (< 256 Mo) sur 50 000 cas |
| TI-12 | Aucun fichier de dump dans le dépôt ni dans `storage` versionné |

## 11. UAT

- **Participants** : 1 admin BESYP, 2 à 3 pairs (dont un utilisateur mobile), 1 observateur juridique/conformité.
- **Environnement** : préproduction avec données anonymisées issues de l'import, accès HTTPS, comptes nominatifs.
- **Scénarios** (liés aux parcours PC-01 à PC-10) : connexion et 2FA ; déclarer un cas en moins de 3 minutes sur mobile ; ajouter un suivi et clore ; supervision et réaffectation ; rapport mensuel et export en moins de 5 minutes ; demande de droit d'accès ; vérification qu'un pair ne voit pas les dossiers d'un autre.
- **Mesures** : temps de tâche, erreurs, satisfaction (1 à 5), anomalies classées (bloquante, majeure, mineure).
- **Cadence** : séances à chaque jalon J2 à J5 ; recette finale en phase 11.
- **Sortie** : 0 bloquante, 0 majeure ouverte (ou acceptée par écrit), satisfaction moyenne ≥ 4, procès-verbal signé par BESYP.

## 12. Critères d'acceptation et de sortie

| Critère | Seuil |
|---|---|
| Tests automatisés | 100 % verts en CI |
| Couverture | > 80 % du code applicatif ; 100 % des Policies et des Actions de sécurité |
| Tests de sécurité TS-01 à TS-16 | 100 % verts, aucune exception |
| Vulnérabilités critiques/élevées ouvertes | 0 |
| Parité d'import et de rapports | 0 écart non expliqué |
| Accessibilité | 0 violation axe sérieuse/critique ; audit manuel signé |
| Performance | Budgets et scores Lighthouse atteints ; p95 conforme |
| Journaux pendant la recette | 0 avertissement PHP/Livewire |
| UAT | Voir §11 |
| Restauration de sauvegarde | Réussie et chronométrée |

## 13. Matrice de traçabilité

| Constat d'audit | Test(s) | Exigence(s) |
|---|---|---|
| SEC-C1 / ARC-S1 | TS-01, TS-01b, ARCH-05 | EX-SEC-01, 02 |
| SEC-C2 / ARC-S2 | TS-03 | EX-AUT-04 |
| SEC-C3 / ARC-S3, S4 | TS-04 | EX-AUT-01, 02 |
| SEC-C4 / ARC-S5 | TS-02, TL-04, TL-05 | EX-VIC-03, EX-CAS-03 |
| SEC-C5 / ARC-S9 | TS-05, ARCH-06, TI-12 | EX-SEC-05, EX-SEC-12, 13 |
| SEC-E1 / ARC-S6 | TS-01b, ARCH-05 | EX-SEC-02 |
| SEC-E2 | TS-09 | EX-SEC-03 |
| SEC-E3 / ARC-S8 | TS-06 | EX-AUT-03, 05, 06 |
| SEC-E4 | TS-02, TS-12, TS-07 | EX-VIC-04, 05 |
| SEC-E5 | TS-07 | EX-VIC-05 |
| SEC-E6 / ARC-S7 | TS-10, ARCH-05 | EX-SEC-06 |
| SEC-E7 | TS-11 | EX-SEC-07 |
| SEC-M1 | TS-13 | EX-SEC-08 |
| SEC-M4 | TS-15 | EX-JRN-01..04 |
| SEC-M5 | TS-08, TS-12 | EX-VIC-02, RG-015 |
| SEC-M6 | TS-12, TF-CHT | EX-CHT |
| SEC-M7 | TS-04 | EX-AUT-02 |
| SEC-M8 | TS-14 | EX-PWA-02, 04 |
| FSE-S1..S10 | §7 SEO, TF-PWA | EX-SEO |
| FSE-A1..A10 | §7 accessibilité | EX-ACC |
| FSE-P1..P6 | §7 performance | EX-PER |
| ARC §3.2 rapports/exports | §8, TF-RAP | EX-RAP |
| ARC §2.3 / import | §10 | EX-IMP |
