# STANDARDS_DEVELOPPEMENT

Projet **besypo-laravel**. Version 1.0, 7 décembre 2026. Conventions obligatoires pour tout le code (PHP, Laravel, Livewire, Blade, JavaScript, CSS, Git, CI). Architecture : [SRS.md](SRS.md) §4 ; tests : [PLAN_DE_TESTS.md](PLAN_DE_TESTS.md) ; sécurité : [NFRS.md](NFRS.md) §2. Versions du squelette : PHP 8.3, Laravel 13.45, Livewire 4.4 ; toute API Livewire non utilisée jusqu'ici est vérifiée dans la documentation 4.x avant adoption.

## Sommaire
1. [Principes](#1-principes)
2. [Structure des dossiers](#2-structure-des-dossiers)
3. [Nommage](#3-nommage)
4. [PHP et Laravel](#4-php-et-laravel)
5. [Validation](#5-validation)
6. [Autorisation et sécurité](#6-autorisation-et-sécurité)
7. [Livewire](#7-livewire)
8. [Blade et composants](#8-blade-et-composants)
9. [JavaScript et Alpine](#9-javascript-et-alpine)
10. [CSS et Tailwind](#10-css-et-tailwind)
11. [Notifications et toasts](#11-notifications-et-toasts)
12. [Gestion des erreurs et journalisation](#12-gestion-des-erreurs-et-journalisation)
13. [Base de données](#13-base-de-données)
14. [Tests](#14-tests)
15. [Commentaires et documentation](#15-commentaires-et-documentation)
16. [Revue de code](#16-revue-de-code)
17. [Git](#17-git)
18. [Intégration continue](#18-intégration-continue)
19. [Interdits](#19-interdits)

## 1. Principes

1. **Sécurité par conception** : l'autorisation et la validation ne sont jamais optionnelles (leçon des audits : SEC-C1 à C5).
2. **Couches strictes** : Domain, Actions, Services, Livewire, Policies (SRS §4.1).
3. **Lisibilité d'abord** : code simple, noms explicites, petites unités.
4. **Tout en français côté utilisateur**, code et noms techniques cohérents (voir §3).
5. **Aucune donnée réelle ni secret** dans le dépôt, les tests ou les journaux.

## 2. Structure des dossiers

Voir [SRS.md](SRS.md) §4.2. Rappels :
- `app/Domain/{Enums,ValueObjects,Rules,Events,Exceptions}` : PHP pur.
- `app/Actions/<Module>/<Verbe><Objet>.php` : une classe `final`, une méthode publique `handle()`.
- `app/Services/<Domaine>/` : capacités techniques.
- `app/Livewire/{Auth,Admin,Pair,Partage}/<Module>/` : pages (`Index`, `Show`, `Form`).
- `app/Policies/` : une Policy par modèle protégé.
- `resources/views/{layouts,components,livewire,emails,pdf}/` ; `resources/js`, `resources/css`.
- `lang/fr/` : toutes les chaînes utilisateur.
- `tests/{Unit,Feature,Livewire,Browser,Arch,Parity}/`.
- `docs/` : documentation (ce dossier) ; ADR dans `docs/adr/`.

## 3. Nommage

| Élément | Convention | Exemple |
|---|---|---|
| Classes | `PascalCase`, singulier | `Victime`, `DeclarerCas` |
| Actions | Verbe à l'infinitif + objet | `AjouterSuivi`, `ReaffecterDossiersPair` |
| Policies | `<Modèle>Policy` | `CasPolicy` |
| Form Requests / Form Objects | `<Verbe><Objet>Request` / `<Objet>Form` | `EnregistrerVictimeRequest`, `VictimeForm` |
| Composants Livewire | `<Module>\<Page>` | `Pair\Cas\Index`, `Admin\Pairs\Form` |
| Enums | `PascalCase`, cas en `PascalCase` en PHP, valeur stockée en `snake_case` | `StatutCas::EnCours` = `en_cours` |
| Méthodes et variables | `camelCase` | `peutEtreClos()` |
| Routes (URL) | `kebab-case` français | `/pair/cas/nouveau` |
| Noms de routes | `zone.module.action` | `admin.pairs.index` |
| Tables et colonnes | `snake_case` français, pluriel | `suivis_cas` (voir BASE_DE_DONNEES §1) |
| Clés de langue | `module.contexte.cle` | `cas.messages.cree` |
| Vues | `kebab-case` | `cas/fiche-resume.blade.php` |
| Composants Blade | `x-<nom>` en `kebab-case` | `x-kpi`, `x-table` |
| Classes CSS utilitaires | Tailwind ; classes de composant préfixées | `bp-` si nécessaire |
| Fichiers JS | `kebab-case` | `toasts.js` |
| Variables d'environnement | `MAJUSCULES_SNAKE`, préfixe `BESYPO_` pour le métier | `BESYPO_HASH_KEY` |
| Identifiants de documentation | `RG-`, `EX-`, `US-`, `TS-`… | voir README |

Langue du code : les termes métier du domaine restent en français (Victime, Cas, Suivi, Pair) pour rester alignés avec la documentation et les utilisateurs ; les termes techniques sont en anglais (Service, Action, Policy). Pas de mélange dans un même nom court (`getVictime`, pas `getVictim`).

## 4. PHP et Laravel

- `declare(strict_types=1);` dans tous les fichiers PHP applicatifs ; typage des paramètres, retours et propriétés ; `final` par défaut sur Actions et Services.
- Style : Laravel Pint (preset Laravel) ; Larastan niveau 8 sans erreur ; pas de `@phpstan-ignore` sans commentaire justifié.
- Injection de dépendances par constructeur ; pas de façade dans le Domain ; façades tolérées dans Livewire, Console et Providers.
- Une Action = un cas d'usage ; elle ouvre la transaction (`DB::transaction`), applique la règle, journalise, émet les événements ; elle ne connaît ni la requête HTTP ni la session.
- Pas de logique métier dans les contrôleurs, modèles, Livewire, vues ni migrations.
- Eloquent : relations déclarées, `with()` pour éviter le N+1, `chunkById` pour les gros volumes, scopes nommés (`visiblePar`, `actifs`), `$fillable` explicite (jamais `$guarded = []`), casts typés (enums, `encrypted`), `preventLazyLoading` en non-production.
- Pas de `DB::raw` avec une variable ; paramètres liés uniquement.
- Heures : `Carbon`, fuseau `Africa/Porto-Novo`, stockage UTC.
- Configuration : jamais `env()` hors `config/` ; paramètres métier non secrets dans `config/besypo.php` ; paramètres modifiables par l'admin dans la table `parametres`.
- Enums plutôt que chaînes magiques ; constantes plutôt que nombres magiques.
- Méthodes ≤ 30 lignes, classes ≤ 300 lignes, complexité cyclomatique ≤ 10.

## 5. Validation

- **Toute entrée** est validée par une Form Request (HTTP) ou un Form Object Livewire (composants) ; jamais de `$request->all()` ni `extract()`.
- Les règles décrivent type, taille, format, existence et unicité ; les messages sont dans `lang/fr/validation.php` (français, vouvoiement).
- Les identifiants externes (ULID) sont validés (`ulid`) et résolus par le modèle sous un scope d'autorisation, jamais par `find($id)` global.
- Fichiers : `image`/`mimes`/`mimetypes`, `max:5120`, vérification du MIME réel, ré-encodage des images, nom généré.
- Normalisation en entrée (trim, casse de l'e-mail, E.164 du téléphone) dans la Form Request (`prepareForValidation`).
- Les règles de domaine (transitions, consentement, unicité du numéro) sont aussi dans le Domain ou la base : la validation de formulaire n'est pas la seule barrière.

## 6. Autorisation et sécurité

1. **Chaque route** est protégée par middleware (`auth`, `verified`, `2fa`, `statut:actif`, `role:...`) ; toute exception (route publique) est listée et justifiée dans une revue.
2. **Chaque ressource** passe par une Policy (`$this->authorize()`, `@can`, `can:` en route) ; un objet hors périmètre répond **404**.
3. Aucune action d'écriture en GET ; méthodes HTTP correctes ; CSRF actif (Livewire inclus).
4. Mots de passe hachés par le hasher Laravel ; jamais journalisés ; jamais dans un e-mail.
5. Sorties échappées : `{{ }}` ; `{!! !!}` interdit sur contenu utilisateur ; URLs construites par `route()`.
6. Pas de donnée sensible dans les URL, journaux techniques, e-mails, messages d'exception ou jetons JavaScript. Les champs sensibles passent par les casts `encrypted`.
7. Livewire : propriétés publiques = état d'interface non sensible ; identifiants en ULID ; `#[Locked]` sur tout identifiant ou drapeau qui ne doit pas être modifiable par le client ; revalidation et ré-autorisation dans chaque action (`authorize` à chaque appel, pas seulement au montage).
8. Fichiers : disque privé, téléchargement par contrôleur autorisé ou URL signée courte ; jamais sous `public/`.
9. Secrets : `.env` uniquement (jamais versionné), valeurs affichées en [masqué] dans toute documentation et tout journal.
10. Dépendances : `composer audit` et `npm audit` en CI ; justification d'une ADR pour tout nouveau paquet.
11. Limitation de débit sur toute route publique ou sensible (`throttle`).
12. Redirections : internes uniquement (liste blanche).

## 7. Livewire

- Un composant = une responsabilité ; pages (`Index`, `Show`, `Form`) minces ; les actions appellent des **Actions** applicatives.
- Formulaires : Form Objects, `wire:model.blur` (validation en direct), `wire:loading.attr="disabled"` sur les boutons de soumission, `wire:submit` ; erreurs sous les champs.
- Tables : composant partagé avec `WithPagination`, tri et recherche côté serveur (`wire:model.live.debounce.300ms`), pagination 25 par défaut, requête bornée ; aucune collection complète en propriété publique.
- Navigation : `wire:navigate` sur tous les liens internes ; `wire:navigate.hover` pour les écrans fréquents ; scripts de page idempotents (écouteurs délégués, nettoyage au changement de page).
- Chargement différé (`lazy`) pour les blocs lourds (graphiques, onglets) ; squelettes de chargement.
- `wire:poll` uniquement pour la messagerie et le compteur de notifications, intervalle ≥ 5 s, suspendu en onglet masqué.
- Événements : `$this->dispatch('toast', type: 'succes', message: ...)` ; confirmation destructrice via composant partagé.
- Pas de requête SQL ni de règle métier dans le composant ; pas de `DB::`.
- Tester chaque composant avec le plugin Livewire de Pest, y compris la tentative de modification d'une propriété verrouillée.
- API Livewire : s'en tenir à celles documentées pour la version 4.x installée ; en cas de doute, consulter la documentation officielle et noter la décision dans une ADR.

## 8. Blade et composants

- Un seul layout public et un layout application (`LAYOUT.md`) ; sections `main` (`<main id="main" tabindex="-1">`), lien d'évitement, `lang="fr"`.
- Composants anonymes dans `resources/views/components` : `x-button`, `x-input`, `x-select`, `x-textarea`, `x-checkbox`, `x-badge`, `x-kpi`, `x-table`, `x-dialog`, `x-tabs`, `x-empty-state`, `x-toast-host`.
- Chaque champ : `label` visible, `id`/`for`, `autocomplete`, `aria-describedby` vers l'erreur, état d'erreur textuel.
- Icônes SVG inline (sprite) ; textes alternatifs pertinents ; un `h1` par page.
- Pas de logique ni de requête dans les vues ; pas de `@php` volumineux ; `@can` pour l'affichage (la sécurité réelle reste en Policy).
- Textes via `__('...')` ou clés de langue ; aucune chaîne en dur visible (hors développement).
- Les gabarits d'e-mail et de PDF suivent le design system et ne contiennent aucune donnée de victime (e-mails).

## 9. JavaScript et Alpine

- ES modules, empaquetés par Vite ; **aucun jQuery**, aucun CDN, aucun script inline non noncé (CSP).
- Alpine pour l'interaction locale (menus, onglets, dialogues, confirmations, jauge de mot de passe) ; `x-data` simple, logique déportée dans des composants Alpine enregistrés (`Alpine.data`), compatibles avec la CSP configurée (vérifier le build adapté).
- SweetAlert2 via un module unique (`resources/js/toasts.js`) : thème aux tokens, textes français, `aria-live`, durée suffisante ; jamais d'`alert()`/`confirm()` natif.
- Chart.js en `import()` dynamique uniquement sur les écrans de graphiques.
- Service worker unique (`public/sw.js` généré ou plugin PWA) : cache des assets versionnés seulement.
- Style : ESLint + Prettier, `const`/`let`, pas de variable globale, gestion d'erreur explicite, pas de `console.log` committé.
- Accessibilité : gestion du focus à l'ouverture/fermeture des dialogues, raccourcis documentés, Échap pour fermer.
- Aucune donnée sensible dans `localStorage`/`sessionStorage` (brouillons : sélections de listes seulement, jamais de récit).

## 10. CSS et Tailwind

- Tokens du design system (`besyp-refonte/assets/css/refonte.css`) mappés dans la configuration Tailwind : couleurs (violet, indigo, sky, teal, leaf, sun, flame, red, nuit), rayon 28 px pour les cartes, 999 px pour les boutons, 12 à 16 px pour les champs, ombre, Montserrat variable auto-hébergée. Détail : `UI_UX_DESIGN_SYSTEM.md`.
- Classes utilitaires Tailwind dans les vues ; extraction en composants Blade (pas de `@apply` à outrance) ; CSS maison limité aux jetons et composants complexes.
- Boutons pilule 48 px minimum, champs 48 px, cibles tactiles ≥ 44 px.
- `:focus-visible` toujours visible (3 px, indigo), jamais `outline: none` sans remplacement.
- Contrastes AA obligatoires (palette AA du design system)  ; l'information n'est jamais portée par la couleur seule.
- Mobile d'abord ; points de rupture 390, 768, 1024, 1440 ; aucun défilement horizontal.
- `prefers-reduced-motion` respecté ; transitions courtes.
- Budgets : CSS ≤ 40 Ko gzip ; aucune police ou ressource tierce ; images avec `width`/`height`, WebP/AVIF, `loading="lazy"` hors première vue.

## 11. Notifications et toasts

- Toute action utilisateur se termine par un retour visible : toast de succès ou d'erreur (`TOAST.md`), message issu de `lang/fr` (catalogue FRS §15).
- Types : `succes`, `erreur`, `info`, `avertissement` ; durée 5 s (8 s pour erreurs), fermable, `role="status"` ou `role="alert"`.
- Confirmation de toute action destructrice ou irréversible (SweetAlert2), avec motif si exigé (RG-025).
- Notifications Laravel (`database`, `mail`) pour les événements métier (`NOTIFICATIONS_SYSTEM.md`) : contenu **sans donnée de victime** ; mise en file ; échec d'envoi ne bloque jamais l'action métier.
- Les erreurs de validation s'affichent sous les champs ; les erreurs système en toast avec référence.

## 12. Gestion des erreurs et journalisation

- Exceptions métier dédiées dans `app/Domain/Exceptions` ; interceptées par les composants/contrôleurs et converties en messages français ; jamais d'`catch` qui avale silencieusement.
- Gestionnaire global (`bootstrap/app.php`) : vues 403/404/419/429/500/503 en français, aucune trace en production, référence d'incident corrélée au journal.
- Journal technique : `storage/logs` (hors webroot), format JSON, rotation quotidienne ; **aucune donnée personnelle, aucun jeton, mot de passe ou récit** (masquage).
- Journal d'audit métier : spatie/laravel-activitylog (écritures) et journal « acces » (consultations), via les Actions ; propriétés sans valeur sensible en clair (RG-040).
- Aucun `dd()`, `dump()`, `var_dump()` ni `ray()` dans le code committé ; `APP_DEBUG=false` hors local.
- PDO en mode exception ; pas de `@` de suppression d'erreur.

## 13. Base de données

- Migrations réversibles, une par thème, noms explicites (BASE_DE_DONNEES §8) ; jamais de modification d'une migration déjà exécutée en production (nouvelle migration à la place).
- Clés étrangères et index explicites ; `CHECK` pour les invariants simples ; `utf8mb4_unicode_ci`.
- Pas de requête destructrice sur des données existantes dans une migration.
- Seeders idempotents ; `DemoSeeder` refuse tout environnement hors `local`.
- Chiffrement via casts ; empreintes via le service dédié ; aucune écriture directe des champs chiffrés hors modèle.
- Transactions pour toute opération multi-tables.

## 14. Tests

- Pest ; un test par règle de gestion et par constat d'audit (PLAN_DE_TESTS) ; noms de tests en français décrivant le comportement (« un pair ne peut pas voir la victime d'un autre pair »).
- Aucun test ne dépend de l'ordre ni de données réelles ; factories uniquement.
- Couverture > 80 %, 100 % Policies et Actions de sécurité ; tests d'architecture `arch()` maintenus.
- Un bug corrigé = un test de non-régression.

## 15. Commentaires et documentation

- Le code se lit sans commentaire ; commenter le **pourquoi** (règle de gestion `RG-xxx`, contrainte légale, contournement), pas le comment.
- PHPDoc seulement quand le typage ne suffit pas (génériques, tableaux typés) ; références aux exigences dans les classes clés (`@see RG-022`).
- Pas de code commenté committé ; pas de TODO sans identifiant de ticket ou de question ouverte (`TODO(Q-08)`).
- Décisions structurantes : ADR courte dans `docs/adr/NNNN-titre.md` (contexte, décision, conséquences).
- Documentation à jour dans la même modification que le code ([README.md](README.md) pour l'index).

## 16. Revue de code

Toute modification est relue avant fusion. Liste de contrôle :
1. Autorisation : middleware + Policy + test d'accès croisé.
2. Validation : Form Request/Form Object, pas d'entrée non validée.
3. Données sensibles : chiffrées, absentes des URL, journaux, e-mails.
4. Requêtes : pas de N+1, pagination, index, pas de SQL concaténé.
5. Journalisation : écriture et accès journalisés.
6. Accessibilité : labels, focus, contrastes, clavier, `lang`.
7. Messages en français, catalogue respecté, toasts présents.
8. Tests ajoutés et verts, couverture non dégradée.
9. Pas de secret, de donnée réelle, de fichier généré, de code mort.
10. Documentation et migrations cohérentes ; retour arrière possible.
Aucune fusion sans au moins un relecteur autre que l'auteur ; les changements de sécurité, de migration ou d'import exigent la relecture du référent sécurité.

## 17. Git

- Dépôt **local uniquement** pendant le développement : aucun remote, aucun push avant la fin (décision client). La publication GitHub est l'étape finale de la phase 11, après recette signée.
- Branches : `main` (stable), `feature/<phase>-<sujet>`, `fix/<sujet>` ; fusion par petites unités.
- **Commits en français**, à l'impératif présent, ≤ 72 caractères pour la ligne de titre, corps explicatif si nécessaire ; référencer les exigences (`EX-CAS-02`, `RG-020`). Exemple : `Ajoute la génération transactionnelle du numéro de cas (EX-CAS-02)`.
- Un commit = un changement cohérent, tests inclus ; pas de commit « WIP » sur `main`.
- **Jamais de secret** : `.env`, clés, mots de passe, jetons, dumps SQL, journaux, exports, fichiers d'`error_log`, archives de données réelles. `.gitignore` obligatoire (`.env*` sauf `.env.example`, `*.sql`, `*.sql.gz`, `storage/*`, `/public/storage`, `node_modules`, `vendor`, exports) ; contrôle de secrets en pré-commit et en CI.
- Si un secret ou une donnée réelle est committé par erreur : le considérer comme compromis, le révoquer/changer, purger l'historique avant toute publication.
- Les fichiers du projet legacy ne sont jamais copiés dans le dépôt.

## 18. Intégration continue

Exécutée localement tant qu'il n'y a pas de dépôt distant, puis reprise en workflow du dépôt à la publication. Étapes bloquantes :
1. `composer validate` et installation depuis le `composer.lock`.
2. Pint (`--test`), Larastan niveau 8, ESLint/Prettier, Stylelint.
3. Pest : unitaires, fonctionnels, Livewire, architecture ; couverture avec seuil.
4. Tests de sécurité TS-* et de parité (jeux synthétiques).
5. `composer audit`, `npm audit` (échec sur haute/critique), scan de secrets, contrôle d'absence de `*.sql`/`.env` suivis.
6. Build Vite en production : budgets de poids (JS ≤ 120 Ko gzip, CSS ≤ 40 Ko gzip).
7. Lighthouse CI et axe-core sur les écrans clés (avant jalon).
8. Vérification des migrations : `migrate:fresh --seed` en base de test, puis `migrate:rollback`.
Déploiement (phase 11) : sauvegarde, mode maintenance, `composer install --no-dev --optimize-autoloader`, `php artisan migrate --force` (compte de migration), caches (`config`, `route`, `view`, `event`), `npm run build` fait hors serveur, vérification de santé, levée de maintenance ; retour arrière documenté.

## 19. Interdits

`extract($_POST)` ; SQL concaténé ; `{!! !!}` sur contenu utilisateur ; action destructrice en GET ; id séquentiel dans les URL ; fichier utilisateur sous `public/` ; secret dans le code, les logs ou le dépôt ; `display_errors` en production ; jQuery et CDN tiers ; `alert()`/`confirm()` natifs ; `user-scalable=no` ; `outline: none` sans remplacement ; logique métier dans Livewire/contrôleur/vue ; liste non paginée ; cache de page privée par le service worker ; push sur un dépôt distant avant la recette finale.
