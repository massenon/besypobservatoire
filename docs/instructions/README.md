# Instructions de conception – besypo-laravel

Refonte Laravel de l'application legacy « EYA – BESYPO Observatoire National » (suivi de victimes et de cas de violences ; rôles admin et pair). Ces documents sont des **instructions exécutables** par un développeur ou un agent sans autre contexte.

Sources : audits `audit_besypo_architecture.md`, `audit_besypo_securite.md`, `audit_besypo_front_seo.md` (scratchpad de la session), code legacy `C:\Projects\sighcnt\besypo` (lecture seule), design system `C:\Projects\ganho\besyp-refonte\assets\css\refonte.css` et `besyp-site`, composants d'esprit `ganhovbg` (`gn-admin.js`, DataTables FR, `<dialog>`).

## Décisions du client (non négociables)
Base de données neuve et optimale (import legacy par seeders) ; PHP 8.3 ; Laravel 13 ; Livewire 4 + `wire:navigate` ; Alpine.js ; Tailwind + tokens du design system ; SweetAlert2 (toasts et confirmations) ; tables réactives Livewire ; Fortify + 2FA ; spatie/permission ; spatie/activitylog ; zones privées en `noindex` ; WCAG 2.2 AA ; Lighthouse > 90 ; chargement < 2 s ; `alt` ET `title` sur chaque image ; hiérarchie H1-H4 stricte ; responsive 1440 / 1024 / 768 / 390.

## Index
| # | Document | Sujet |
|---|---|---|
| 1 | [ARCHITECTURE_DES_PROCESSUS_METIER_DE_CHAQUE_PAGE](ARCHITECTURE_DES_PROCESSUS_METIER_DE_CHAQUE_PAGE.md) | Chaque écran legacy -> page Livewire cible, processus Mermaid |
| 2 | [CARTOGRAPHIE_DES_MODULES](CARTOGRAPHIE_DES_MODULES.md) | Modules, tables, composants, routes, permissions |
| 3 | [ROLES_ET_PERMISSIONS](ROLES_ET_PERMISSIONS.md) | Rôles, matrice, portées, policies |
| 4 | [UI_UX_DESIGN_SYSTEM](UI_UX_DESIGN_SYSTEM.md) | Tokens, composants, états |
| 5 | [THREESTEP_INSCRIPTION_LOGIN_DECONNEXION_VERROUILLAGE_SESSION_USER_INSTRUCTION](THREESTEP_INSCRIPTION_LOGIN_DECONNEXION_VERROUILLAGE_SESSION_USER_INSTRUCTION.md) | Parcours d'accès |
| 6 | [SECURITE_LOGIN](SECURITE_LOGIN.md) | Politique de sécurité, remédiation de l'audit |
| 7 | [NOTIFICATIONS_SYSTEMS_INSTRUCTION](NOTIFICATIONS_SYSTEMS_INSTRUCTION.md) | Notifications |
| 8 | [TOAST_INSTRUCTION](TOAST_INSTRUCTION.md) | Toasts SweetAlert2 |
| 9 | [LAYOUT_INSTRUCTION](LAYOUT_INSTRUCTION.md) | Gabarits Blade |
| 10 | [PAGES_KPIS_UX_INSTRUCTIONS](PAGES_KPIS_UX_INSTRUCTIONS.md) | KPIs, accès rapides, filtres |
| 11 | [SANITY_CHECK_COMPLET](SANITY_CHECK_COMPLET.md) | Checklist avant livraison |
| 12 | [STRICT_RESPECT_PAGE_STRUCTURE_INSTRUCTION](STRICT_RESPECT_PAGE_STRUCTURE_INSTRUCTION.md) | Structure obligatoire d'une page |
| 13 | [PERFORMANCE_LOAD_FAST](PERFORMANCE_LOAD_FAST.md) | Budgets et techniques |
| 14 | [RESPONSIVE_BEHAVIOR_INSTRUCTION](RESPONSIVE_BEHAVIOR_INSTRUCTION.md) | Comportement responsive |
| 15 | [MODAL_FORMULAIRE_CRUD_INSTRUCTION](MODAL_FORMULAIRE_CRUD_INSTRUCTION.md) | Modales/offcanvas CRUD |
| 16 | [MODAL_DELETE_POPUP_WARNING](MODAL_DELETE_POPUP_WARNING.md) | Suppression |
| 17 | [AUDIT_DE_CONCEPTION_ET_DE_STRUCTURE](AUDIT_DE_CONCEPTION_ET_DE_STRUCTURE.md) | Grille de contrôle mesurable |
| 18 | [GLOSSAIRE](GLOSSAIRE.md) | Termes |

Documents voisins (dans `docs/`, écrits par ailleurs, référencés par nom) : BRS, PRD, SRS, FRS, NFRS, BASE_DE_DONNEES, PLAN_IMPLEMENTATION, PLAN_DE_TESTS, STANDARDS_DEVELOPPEMENT.

## Ordre de lecture conseillé
GLOSSAIRE -> ROLES_ET_PERMISSIONS -> CARTOGRAPHIE_DES_MODULES -> ARCHITECTURE_DES_PROCESSUS -> SECURITE_LOGIN + THREESTEP -> UI_UX_DESIGN_SYSTEM + LAYOUT + STRICT_RESPECT -> le reste. SANITY_CHECK_COMPLET et AUDIT_DE_CONCEPTION servent en continu.

## Règles transversales (rappel)
1. Aucune valeur secrète (BD, SMTP, clés) dans le code, les docs, les tests ni les seeders : `.env` hors webroot.
2. Aucune donnée réelle de victime en développement : seeders de démonstration fictifs (Faker `fr_FR`, e-mails en `*.invalid`).
3. Webroot = `public/`. Aucune page legacy n'est portée telle quelle : chaque écran est reconstruit.
4. Orientation sexuelle, santé, récit de violence = données sensibles : jamais dans les logs, notifications, e-mails, URL ni titres de page.
5. Chaque document ci-dessous définit des règles numérotées (R1, R2…) citables dans les revues de code.

## Versions (squelette installé)
Laravel 13.45 (PHP ^8.3) et **Livewire 4.4**. Les extraits de code de ces documents (attributs `#[Url]`, `#[Computed]`, `#[Locked]`, `#[Lazy]`, `#[Layout]`, Form Objects, `@persist`, `wire:navigate`, `wire:model.blur/.live`) sont issus de l'API Livewire 3 : **à vérifier contre la documentation Livewire 4 et le code du squelette avant usage** (en v4 les composants peuvent aussi être en fichier unique, et le comportement par défaut de `wire:model` / du chargement des scripts peut différer). En cas de divergence, la doc de la version installée prime ; corriger le document concerné.
