# SRS : Software Requirements Specification

Projet **besypo-laravel**. Version 1.0, 7 décembre 2026. Dérive de [BRS.md](BRS.md) et [PRD.md](PRD.md). Les écrans sont détaillés dans [FRS.md](FRS.md), les exigences non fonctionnelles dans [NFRS.md](NFRS.md), la base dans [BASE_DE_DONNEES.md](BASE_DE_DONNEES.md).

## Sommaire
1. [Introduction](#1-introduction)
2. [Vue d'ensemble du système](#2-vue-densemble-du-système)
3. [Choix techniques justifiés](#3-choix-techniques-justifiés)
4. [Architecture logicielle](#4-architecture-logicielle)
5. [Exigences fonctionnelles (EX-)](#5-exigences-fonctionnelles-ex-)
6. [Interfaces](#6-interfaces)
7. [Contraintes et décisions d'architecture](#7-contraintes-et-décisions-darchitecture)
8. [Matrice de traçabilité](#8-matrice-de-traçabilité)

## 1. Introduction

Ce document fixe les exigences logicielles de la nouvelle application et l'architecture cible. Version du squelette : PHP ^8.3, Laravel 13.45, Livewire 4.4 (contrainte à resserrer en ^4.4, risque R-09 ; les API Livewire citées sont à vérifier sur la doc 4.x : Form Objects, `wire:navigate`, `wire:poll`, `wire:model.blur`, chargement différé). Les noms de dossiers et classes ci-dessous sont des conventions à respecter (voir [STANDARDS_DEVELOPPEMENT.md](STANDARDS_DEVELOPPEMENT.md)).

Documents d'instructions complémentaires, rédigés séparément et référencés par leur nom : `ROLES_ET_PERMISSIONS.md` (matrice rôles/permissions détaillée), `UI_UX_DESIGN_SYSTEM.md`, `LAYOUT.md`, `TOAST.md`, `NOTIFICATIONS_SYSTEM.md`, `SECURITE_LOGIN.md`, `CARTOGRAPHIE_DES_MODULES.md`, `GLOSSAIRE.md`.

## 2. Vue d'ensemble du système

```mermaid
flowchart LR
  subgraph Clients
    B[Navigateur / PWA]
  end
  subgraph Application Laravel
    MW[Middleware : HTTPS, en-têtes, throttle, auth, 2FA, rôle]
    LW[Livewire 4 : pages, tables, formulaires]
    ACT[Actions / cas d'usage]
    DOM[Domain : enums, règles, événements]
    POL[Policies]
    SRV[Services : export, chiffrement, fichiers, notifications]
    ELO[Eloquent / repositories]
  end
  B --> MW --> LW --> ACT
  LW --> POL
  ACT --> DOM
  ACT --> SRV
  ACT --> ELO
  ELO --> DB[(MySQL 8)]
  SRV --> FS[(Disque privé)]
  SRV --> SMTP[SMTP]
  ACT -->|événements| LOG[activitylog]
  CMD[Artisan : import legacy, rétention, sauvegarde] --> ACT
```

Typologie des utilisateurs : voir BRS §3. Modes d'exécution : web (HTTP), console (Artisan), planificateur (cron `schedule:run`).

## 3. Choix techniques justifiés

| Choix | Justification | Alternative écartée |
|---|---|---|
| PHP 8.3 / Laravel 13 | Imposé par le squelette ; typage strict, enums natifs, support long ; remplace l'architecture procédurale (ARC §1). | Conserver PHP 8.1 legacy |
| Livewire 4 + `wire:navigate` | Interfaces réactives en PHP, navigation sans rechargement, état typé qui supprime les warnings « Undefined » du legacy ; adapté à une petite équipe. | SPA React/Vue + API (plus de surface, double validation) |
| Alpine.js | Interactions locales (menus, onglets, modales, confirmations) sans jQuery (SEC-F1). | jQuery, Bootstrap JS |
| Tailwind + Vite | Un seul système de styles aligné sur `besyp-site` ; tokens `refonte.css` mappés dans la configuration ; purge et empaquetage auto (FSE-P1, P3). | Bootstrap 4 en trois copies (ARC §4) |
| MySQL 8 | Hébergement existant ; JSON, index fonctionnels, contraintes CHECK, utf8mb4. | PostgreSQL (non disponible sur cPanel courant) |
| Laravel Fortify (+ UI Livewire maison) | Backend d'authentification sans vue imposée : connexion, reset, 2FA TOTP, confirmation de mot de passe ; vues Blade/Livewire au design BESYP. | Breeze/Jetstream (UI imposée) ; auth maison |
| spatie/laravel-permission | Rôles et permissions en base, cache, intégration Policies/`@can` ; remplace `type_admin` ('pair', 'guest', ''). | Colonne enum seule |
| spatie/laravel-activitylog | Journal d'activité structuré (sujet, causeur, propriétés) ; remplace la table `logs` en texte libre (SEC-M4). | Journal artisanal |
| Policies + Form Requests | Autorisation et validation centralisées, testables ; suppriment les gardes `?id=` (SEC-M2) et les concaténations (SEC-E1). | Contrôle dans les vues |
| Stockage privé (`storage/app/private`) | Photos et pièces jointes jamais dans le webroot (SEC-E4, E5). | `public/assets/img` |
| Casts `encrypted` + empreintes (blind index) | Chiffrement des champs sensibles au repos, recherche d'égalité par HMAC (voir BASE_DE_DONNEES §5). | Chiffrement disque seul |
| SweetAlert2 | Toasts et confirmations homogènes (voir `TOAST.md`) ; remplace les `alert()` et modales Bootstrap. | Modales maison |
| Livewire tables (maison, `WithPagination`) | Pagination, tri, recherche côté serveur ; remplace DataTables client (SEC §5 performance). | DataTables 1.10 |
| Laravel Excel (ou openspout) + DomPDF | Exports serveur contrôlés (ARC §3.2) ; choix final en phase 7 selon mémoire disponible. | Exports navigateur |
| Pest (sur PHPUnit) | Tests lisibles ; Livewire testing, architecture tests (`arch()`) pour garantir les couches. | Tests manuels |
| Files en base + cron | Compatible hébergement mutualisé (R-07). | Redis/Horizon |

Décision de gouvernance : toute nouvelle dépendance Composer ou npm est justifiée dans une ADR courte (dossier `docs/adr/`, à créer au besoin) et épinglée.

## 4. Architecture logicielle

### 4.1 Principe : Clean Architecture adaptée à Laravel

Règle de dépendance : les couches intérieures ne connaissent pas les extérieures. Laravel (Eloquent, HTTP, Livewire) reste un détail d'implémentation en périphérie, mais on n'impose pas de repository pour chaque modèle (pragmatisme : Eloquent est utilisé dans les Actions et requêtes dédiées).

| Couche | Dossier | Rôle | Peut dépendre de | Interdit |
|---|---|---|---|---|
| Domain | `app/Domain/` | Enums métier (`StatutCas`, `RoleUtilisateur`, `TypeService`…), objets-valeur (`NumeroCas`), règles pures (`TransitionsStatutCas`), événements de domaine, exceptions métier. | PHP uniquement | Eloquent, HTTP, Livewire, façades |
| Actions | `app/Actions/<Module>/` | Un cas d'usage = une classe `final` avec `handle()` : `DeclarerCas`, `AjouterSuivi`, `ChangerStatutCas`, `ApprouverPair`, `AnonymiserVictime`. Transaction, autorisation métier, événements. | Domain, Models, Services | Request, Livewire, session |
| Services | `app/Services/` | Capacités techniques : `NumeroCasGenerator`, `ChiffrementIndexeur` (blind index), `FichiersPrives`, `ExportateurRapports`, `Notificateur`, `ImportLegacy\*`. | Domain, Models | Livewire |
| Models | `app/Models/` | Eloquent : relations, casts, scopes (`visiblePar($user)`), `SoftDeletes`. Pas de logique de cas d'usage. | Domain (enums) | Livewire |
| Policies | `app/Policies/` | Autorisation par rôle et par propriété (`CasPolicy`, `VictimePolicy`, `UserPolicy`, `ReferentielPolicy`…). | Domain, Models | — |
| Http | `app/Http/` | Middleware, Form Requests, contrôleurs minces (téléchargement de fichiers, exports, webhooks). | Actions | Eloquent direct pour écrire |
| Livewire | `app/Livewire/<Zone>/<Module>/` | Pages, tables, formulaires : valident (Form Objects), autorisent (`authorize`), délèguent aux Actions, émettent toasts. | Actions, Policies, Models (lecture) | SQL brut, règles métier |
| Console | `app/Console/Commands/` | `besypo:import-legacy`, `besypo:retention`, `besypo:admin-creer`, `besypo:verifier-sante`. | Actions, Services | — |
| Support | `app/Support/` | Helpers sans état (formats, dates). | — | — |

Les règles de couches sont vérifiées par des tests d'architecture Pest (`arch()`), voir PLAN_DE_TESTS §3.

### 4.2 Arborescence cible

```
app/
  Actions/{Auth,Pairs,Victimes,Cas,Suivi,Chat,Rapports,Droits,Referentiels}/
  Console/Commands/
  Domain/{Enums,ValueObjects,Rules,Events,Exceptions}/
  Http/{Controllers,Middleware,Requests}/
  Livewire/{Auth,Admin,Pair,Partage}/...
  Models/
  Notifications/
  Policies/
  Providers/
  Services/{Export,Fichiers,Securite,Import,Notification}/
  Support/
config/{besypo.php}            # paramètres métier non secrets (durées, seuils)
database/{migrations,seeders,factories}/
resources/{views/{layouts,components,livewire,pdf,emails},css,js}/
routes/{web.php,console.php}
tests/{Unit,Feature,Livewire,Browser,Arch,Parity}/
docs/
```

### 4.3 Routage et zones

| Zone | Préfixe | Garde | Contenu |
|---|---|---|---|
| Publique | `/` | aucun | connexion, mot de passe oublié, demande d'accès, pages légales, erreurs, `robots.txt`, `sitemap.xml`, manifest |
| Application | `/app` | `auth`, `verified`, `2fa`, `statut:actif` | pages communes (tableau de bord, profil, messagerie, notifications) |
| Administration | `/admin` | + `role:admin` | pairs, référentiels, paramètres, journal, droits, tous les cas/victimes, rapports |
| Pair | `/pair` | + `role:pair` | mes victimes, mes cas |

Les routes utilisent des ULID (liaison de modèle par `ulid`), jamais d'id séquentiel ; chaque ressource est résolue via un scope de visibilité (404 hors périmètre). Les anciennes URL legacy (`/admin/dashboard`, `/pair/dashboard`, `/index`, …) sont redirigées en 301 vers l'entrée de connexion unique ; les anciens scripts `delete_*.php` et `change_pair.php` ne sont pas reproduits (404).

### 4.4 Composants transverses

- **Layouts** : `layouts.public`, `layouts.app` (voir `LAYOUT.md`) ; `wire:navigate` sur tous les liens internes ; `<main id="main">`, lien d'évitement.
- **Feedback** : événement Livewire `toast` (type, message) rendu par SweetAlert2 ; confirmations destructrices via `swal-confirm` ; messages en français (voir `TOAST.md`).
- **Notifications** : notifications Laravel (canaux `database`, `mail`), contenu sans donnée de victime (voir `NOTIFICATIONS_SYSTEM.md`).
- **Journal** : trait `LogsActivity` sur modèles, journal « acces » pour consultations, `Activity::causedBy`.
- **Erreurs** : `bootstrap/app.php` : rendu 403/404/419/429/500/503 avec vues françaises, journalisation, aucune trace affichée.
- **Chiffrement** : trait `ChampsChiffres` (casts `encrypted`, génération d'empreintes HMAC avec clé dédiée distincte d'`APP_KEY`).

## 5. Exigences fonctionnelles (EX-)

Chaque exigence a un identifiant stable, une priorité (MoSCoW), la source (BM/RG/audit) et un critère d'acceptation (CA). Les exigences non fonctionnelles sont dans [NFRS.md](NFRS.md) (`EX-PER`, `EX-ACC`, `EX-SEO`, `EX-OPS`, `EX-SEC` de niveau plateforme restent ici pour la sécurité applicative).

### 5.1 Authentification et comptes (EX-AUT)
| ID | Exigence | Prio | Source | Critère d'acceptation |
|---|---|---|---|---|
| EX-AUT-01 | Un unique formulaire de connexion par e-mail pour admin et pair, rôle déterminé côté serveur ; aucun compte ne peut accéder à une zone qui n'est pas la sienne. | Must | RG-001, SEC-C3, ARC-S3 | Un pair demandant `/admin/*` reçoit 403 ; un compte sans rôle ne se connecte pas. |
| EX-AUT-02 | Pas d'inscription publique active : une « demande d'accès » crée une entrée `en_attente` sans droit ; approbation/invitation par admin. | Must | RG-001, RG-002, SEC-M7, ARC-S4 | Aucune route `register` ouvrant une session ; compte `en_attente` refusé à la connexion. |
| EX-AUT-03 | Politique de mots de passe (12 caractères, non compromis), limitation de tentatives, verrouillage temporaire, messages non énumérants. | Must | RG-006, SEC-E3 | 6e tentative bloquée ; message identique compte inconnu/mauvais mot de passe. |
| EX-AUT-04 | Réinitialisation par e-mail : jeton aléatoire haché, expiration 60 min, usage unique, réponse neutre, throttle. | Must | RG-008, SEC-C2 | Jeton rejouable = refusé ; e-mail inexistant = même réponse. |
| EX-AUT-05 | 2FA TOTP (Fortify) obligatoire pour admin, paramétrable pour pair ; codes de récupération ; confirmation du mot de passe avant actions sensibles. | Must | RG-003, RG-007, SEC-E3 | Admin sans 2FA redirigé vers l'activation ; code invalide refusé. |
| EX-AUT-06 | Session : régénération à la connexion, cookies `HttpOnly`, `Secure`, `SameSite=Lax`, expiration après inactivité, déconnexion complète ; « en ligne » = `last_seen_at`. | Must | RG-007, SEC-E3, ARC-S8 | Cookie sans drapeaux = échec du test ; session expirée = redirection connexion. |

### 5.2 Référentiels (EX-REF)
| ID | Exigence | Prio | Source | CA |
|---|---|---|---|---|
| EX-REF-01 | CRUD admin des catégories de cas. | Must | RG-010, BM-004 | Création/édition/désactivation ; unicité en base. |
| EX-REF-02 | CRUD admin des types de violence. | Must | idem | idem |
| EX-REF-03 | CRUD admin des types de service (3 valeurs initiales). | Must | RG-011 | idem |
| EX-REF-04 | Suppression refusée si utilisé ; désactivation ; réordonnancement ; slugs stables. | Must | RG-010 | Suppression d'un type référencé = message explicite. |

### 5.3 Pairs (EX-PAI)
| ID | Exigence | Prio | Source | CA |
|---|---|---|---|---|
| EX-PAI-01 | Création/invitation/approbation d'un pair par un admin ; e-mail et téléphone uniques. | Must | RG-001, RG-012 | Doublon refusé en base et en validation. |
| EX-PAI-02 | Liste paginée, filtrée (statut, ville), triée ; fiche pair avec onglets (Profil, Victimes, Cas, Activité). | Must | BM-003 | Table serveur, 25 lignes par page. |
| EX-PAI-03 | Suspension, réactivation, archivage ; archivage bloqué tant que dossiers actifs. | Must | RG-013 | Message avec décompte. |
| EX-PAI-04 | Réaffectation en masse des victimes/cas d'un pair vers un autre. | Must | RG-013 | Transaction ; journalisée. |
| EX-PAI-05 | Photo de profil privée facultative. | Could | RG-026 | Type/poids validés ; non publique. |

### 5.4 Victimes (EX-VIC)
| ID | Exigence | Prio | Source | CA |
|---|---|---|---|---|
| EX-VIC-01 | Création d'une fiche victime avec code anonyme `VIC-AAAA-NNNNN`, référent pair. | Must | RG-014 | Code unique généré serveur. |
| EX-VIC-02 | Consentement explicite obligatoire, versionné, tracé ; aucune case pré-cochée. | Must | RG-015, SEC-M5, FSE-A3 | Soumission sans consentement refusée ; enregistrement date/version/auteur. |
| EX-VIC-03 | Un pair ne voit que ses victimes ; hors périmètre = 404 ; admin = toutes. | Must | RG-004, SEC-C4 | Tests d'accès croisés (PLAN_DE_TESTS TS-02). |
| EX-VIC-04 | Champs sensibles chiffrés (nom, prénom, e-mail, téléphone, adresse, date de naissance) ; recherche par empreinte. | Must | RG-016, SEC-E4 | Valeur illisible en base ; recherche exacte OK. |
| EX-VIC-05 | Pièces jointes et photo en stockage privé, validation stricte, nom généré, ré-encodage, téléchargement autorisé. | Must | RG-026, SEC-E4, SEC-E5 | URL directe = 404 ; fichier `.php.jpg` refusé. |
| EX-VIC-06 | Détection de doublon potentiel avec avertissement. | Should | RG-012 | Alerte avec lien vers la fiche existante (si dans le périmètre). |
| EX-VIC-07 | Liste paginée, recherche, filtres ; export soumis à permission. | Must | BM-008 | 25 par page ; N+1 absent (test du nombre de requêtes). |
| EX-VIC-08 | Suppression logique avec motif (admin) ; restauration admin. | Must | RG-025, SEC-C1 | Motif obligatoire ; journalisé. |

### 5.5 Cas et suivi (EX-CAS)
| ID | Exigence | Prio | Source | CA |
|---|---|---|---|---|
| EX-CAS-01 | Déclaration d'un cas pour une nouvelle ou une victime existante (assistant à étapes), transaction unique. | Must | RG-021, RG-024 | Échec à l'étape finale = aucune ligne créée. |
| EX-CAS-02 | Numéro de cas unique `CAS-AAAA-NNNNN` serveur ; contrainte d'unicité. | Must | RG-020 | 100 créations concurrentes = 100 numéros distincts. |
| EX-CAS-03 | Un pair ne voit que ses cas (responsable) ; admin tous ; 404 hors périmètre. | Must | RG-004, SEC-C4 | TS-02. |
| EX-CAS-04 | Statuts et transitions contrôlés ; journalisation de chaque transition. | Must | RG-022 | Transition interdite refusée. |
| EX-CAS-05 | Suivis append-only (qualification, action, suivi, date), correction par suivi rectificatif, masquage admin avec motif. | Must | RG-023 | Pas de route d'édition/suppression pour pair. |
| EX-CAS-06 | Liste filtrable (statut, pair, catégorie, violence, service, période), recherche par numéro. | Must | BM-007 | Pagination serveur. |
| EX-CAS-07 | Fiche cas à onglets : Résumé, Suivi, Victime, Pièces jointes, Messages, Historique. | Must | FRS | Voir FRS §6. |
| EX-CAS-08 | Suppression logique avec motif (admin), réouverture admin. | Must | RG-022, RG-025 | Journalisé. |

### 5.6 Messagerie et notifications (EX-CHT, EX-NTF)
| ID | Exigence | Prio | Source | CA |
|---|---|---|---|---|
| EX-CHT-01 | Conversations entre participants autorisés, éventuellement liées à un cas. | Should | RG-030 | Non-participant : 404. |
| EX-CHT-02 | Messages chiffrés, horodatés, accusé de lecture, non supprimables. | Should | RG-031 | Valeur chiffrée en base. |
| EX-CHT-03 | Actualisation par `wire:poll` adaptatif (visible 5 s, masqué suspendu). | Should | ARC §3.2 | Aucune requête en onglet masqué. |
| EX-CHT-04 | Compteur de non-lus calculé par requête agrégée (pas de N+1). | Should | ARC §3.2 | 2 requêtes maximum pour la barre latérale. |
| EX-CHT-05 | Pièces jointes de messages (v1.1, Could). | Could | — | — |
| EX-NTF-01 | Notifications in-app (cloche, liste, marquer lu). | Should | BM-010 | Compteur à jour. |
| EX-NTF-02 | E-mails minimaux sans donnée de victime. | Should | RG-032 | Aucun nom/numéro de cas dans le corps (test). |
| EX-NTF-03 | Préférences de notification par utilisateur. | Could | — | — |
| EX-NTF-04 | Rappels de cas sans suivi depuis N jours (planifié). | Could | BM-010 | Commande planifiée testée. |

### 5.7 Rapports, tableau de bord (EX-RAP, EX-DSH)
| ID | Exigence | Prio | Source | CA |
|---|---|---|---|---|
| EX-RAP-01 | Rapport général (totaux par période). | Must | RG-033 | Parité legacy. |
| EX-RAP-02 | Rapport par mois et sexe (année + mois). | Must | RG-033 | idem |
| EX-RAP-03 | Rapport par pair. | Must | idem | idem |
| EX-RAP-04 | Rapport par type de violence. | Must | idem | idem |
| EX-RAP-05 | Rapport par catégorie. | Must | idem | idem |
| EX-RAP-06 | Rapport par type de service. | Must | idem | idem |
| EX-RAP-07 | Exports serveur XLSX/CSV/PDF, journalisés, permission dédiée, confirmation du mot de passe. | Must | RG-034 | Entrée de journal à chaque export. |
| EX-RAP-08 | Seuil de confidentialité sur petits effectifs pour non-admin. | Should | RG-033 | Cellules < 5 masquées. |
| EX-DSH-01 | Tableau de bord admin : victimes, cas, pairs, suivis, cas par statut, évolution mensuelle. | Should | BM-012 | Compteurs = listes. |
| EX-DSH-02 | Tableau de bord pair : mes victimes, mes cas par statut, derniers suivis. | Should | BM-012 | Périmètre pair. |
| EX-DSH-03 | Graphiques (Chart.js en import dynamique) accessibles (tableau alternatif). | Should | FSE-A10 | Données lisibles en table. |
| EX-DSH-04 | Agrégats rapides et frais : aucun cache (D-62, mesures à l'appui), index couvrants, requêtes agrégées. | Should | ARC perf | Compteurs = listes à l'instant ; 14 requêtes au plus. |
| EX-DSH-05 | Recherche globale, raccourci « / ». | Could | — | Résultats limités au périmètre. |

### 5.8 Journal, paramètres, PWA, conformité (EX-JRN, EX-PAR, EX-PWA, EX-CNF)
| ID | Exigence | Prio | Source | CA |
|---|---|---|---|---|
| EX-JRN-01 | Journal de toutes les écritures (activitylog) avec auteur, IP, objet. | Must | RG-040, SEC-M4 | Chaque Action testée. |
| EX-JRN-02 | Journal d'accès : consultation de fiche victime/cas. | Must | RG-040, SEC-M5 | Entrée par consultation. |
| EX-JRN-03 | Écran admin du journal, filtres, pagination, export. | Must | BM-013 | Filtre par auteur/objet/date. |
| EX-JRN-04 | Aucun contenu sensible en clair dans les propriétés du journal. | Must | RG-040 | Test sur propriétés. |
| EX-PAR-01 | Paramètres de l'organisation (nom, site, contact, adresse, logo). | Should | BM-014 | Persistés, mis en cache. |
| EX-PAR-02 | Paramètres de sécurité (durées de session, 2FA pairs, seuil de confidentialité). | Should | RG-007, RG-033 | Appliqués sans redéploiement. |
| EX-PAR-03 | Paramètres e-mail (test d'envoi) sans afficher les secrets. | Should | FSE F4 | Secret masqué. |
| EX-PAR-04 | Modification des paramètres réservée admin, journalisée. | Must | RG-040 | — |
| EX-PWA-01 | Manifest valide (PNG 192/512, `start_url:"/"`, `prefer_related_applications:false`). | Should | FSE-S10 | Lighthouse PWA. |
| EX-PWA-02 | Un seul service worker : cache des assets versionnés, jamais des pages privées. | Should | SEC-M8 | Hors ligne : page `offline`. |
| EX-PWA-03 | Invitation d'installation discrète. | Could | — | — |
| EX-PWA-04 | Vidage des caches à la déconnexion. | Should | SEC-M8 | Test navigateur. |
| EX-CNF-01 | Texte de consentement versionné (admin). | Should | RG-015 | Version stockée sur chaque consentement. |
| EX-CNF-02 | Module « Droits des personnes ». | Should | RG-042 | Délai de 30 jours suivi. |
| EX-CNF-03 | Commande de rétention/anonymisation (dry-run). | Should | RG-041 | Rapport de la simulation. |
| EX-CNF-04 | Export du registre des traitements (modèle). | Could | — | — |

### 5.9 Sécurité applicative (EX-SEC)
| ID | Exigence | Prio | Source | CA |
|---|---|---|---|---|
| EX-SEC-01 | Aucune action destructrice en GET ; toute action protégée par authentification, Policy et CSRF. | Must | SEC-C1, SEC-E2 | Scan des routes : méthodes non sûres uniquement en POST/PATCH/DELETE. |
| EX-SEC-02 | Aucune requête SQL concaténée ; Eloquent/Query Builder ; Form Requests pour toute entrée. | Must | SEC-E1 | Revue statique + test d'injection. |
| EX-SEC-03 | CSRF actif sur toutes les routes web (Livewire inclus). | Must | SEC-E2 | Requête sans jeton = 419. |
| EX-SEC-04 | Aucune donnée sensible dans les URL, journaux applicatifs, e-mails ou caches publics. | Must | SEC-M2, SEC-E4 | Test de fuite. |
| EX-SEC-05 | `public/` seul webroot ; aucun `error_log`, `.env`, `*.ini`, `*.apk` accessible ; `APP_DEBUG=false` en production. | Must | SEC-C5, ARC-S9 | Requêtes de sondage = 404/403. |
| EX-SEC-06 | Échappement par défaut (Blade `{{ }}`), pas de `{!! !!}` sur contenu utilisateur ; CSP stricte sans `unsafe-inline` (nonce). | Must | SEC-E6, ARC-S7 | Scan de gabarits ; en-tête CSP présent. |
| EX-SEC-07 | En-têtes : HSTS, `X-Content-Type-Options`, `X-Frame-Options`/`frame-ancestors`, `Referrer-Policy`, `Permissions-Policy`. | Must | SEC-E7 | Test d'en-têtes. |
| EX-SEC-08 | Redirections internes uniquement (liste blanche) ; `intended` validé. | Should | SEC-M1 | Redirection externe refusée. |
| EX-SEC-09 | Honeypot et throttle sur les formulaires publics. | Should | SEC-M7 | 429 au-delà du seuil. |

### 5.10 Architecture et import (EX-ARC, EX-IMP)
| ID | Exigence | Prio | Source | CA |
|---|---|---|---|---|
| EX-ARC-01 | Couches Domain/Actions/Services/Livewire/Policies respectées (tests d'architecture). | Must | ARC §5 | `arch()` vert. |
| EX-ARC-02 | Un seul design system, un seul jeu d'assets compilés par Vite. | Must | ARC §4, FSE-P1 | Aucun asset vendor dupliqué. |
| EX-ARC-03 | Pas de variable globale ni `extract($_POST)` ; état Livewire typé (Form Objects). | Must | SEC §5 | Revue. |
| EX-ARC-04 | Validation 100 % par Form Requests/Form Objects ; Eloquent paginé, `with()` contre le N+1. | Must | SEC-E1, ARC | Tests de requêtes. |
| EX-ARC-05 | Configuration par `.env` (jamais versionné) ; `.env.example` sans valeur réelle. | Must | RG-044 | Scan de secrets en CI. |
| EX-IMP-01 | Commande `besypo:import-legacy` lisant un dump fourni à l'exécution, jamais committé. | Must | décision client | Aucun `*.sql` dans le dépôt (hook CI). |
| EX-IMP-02 | Mapping table par table (voir BASE_DE_DONNEES §10). | Must | idem | Matrice testée. |
| EX-IMP-03 | Idempotence (table `import_mappings`, empreinte de ligne). | Must | idem | 2 exécutions = même état. |
| EX-IMP-04 | Mode `--dry-run` et transactions par lot. | Must | idem | Aucune écriture en dry-run. |
| EX-IMP-05 | Rapport de parité (comptes, sommes de contrôle, anomalies). | Must | idem | Fichier de rapport. |
| EX-IMP-06 | Anonymisation obligatoire hors production (`--anonymize`, refus sans). | Must | RG-043 | Refus en environnement non production sans option. |
| EX-IMP-07 | File d'anomalies (`import_anomalies`) consultable. | Must | R-03 | Écran admin. |
| EX-IMP-08 | Rollback d'un lot d'import (`--rollback=<run>`). | Must | idem | Retour à l'état précédent. |

## 6. Interfaces

### 6.1 Interfaces utilisateur
Navigateurs : Chrome/Edge/Firefox/Safari des 2 dernières versions majeures, Android Chrome, iOS Safari ≥ 16 (détail [NFRS.md](NFRS.md)). Design system : `UI_UX_DESIGN_SYSTEM.md` et `refonte.css` (Montserrat, pilule 48 px, rayon 28 px, tokens AA). Écrans : [FRS.md](FRS.md).

### 6.2 Interfaces logicielles et externes
| Interface | Usage | Remarque |
|---|---|---|
| MySQL 8 | Base applicative (connexion `mysql`) et base de transit d'import (connexion `legacy`, schéma temporaire, jamais en production) | utf8mb4_unicode_ci ; connexions limitées (R-07) |
| SMTP | Reset, invitations, notifications | Identifiants dans `.env` uniquement (valeur [masqué]) |
| Disque privé | Pièces jointes, exports temporaires, sauvegardes locales | `storage/app/private` |
| Planificateur | `php artisan schedule:run` chaque minute | cron hébergeur |
| Site vitrine | Lien sortant vers `besyp-site` | statique |
| Aucune API publique en v1 | — | Hors périmètre |

### 6.3 Interfaces matérielles
Aucune.

## 7. Contraintes et décisions d'architecture

| ID | Décision |
|---|---|
| DA-01 | Nouvelle base optimale ; pas de réutilisation du schéma legacy ; import par commande (client). |
| DA-02 | Un seul modèle d'utilisateur (`users`) pour le personnel, le rôle en `spatie/laravel-permission` ; la victime n'a pas de compte (fusion des trois modèles legacy : `admin`, `users`, `profile`). |
| DA-03 | ULID publics + id numériques internes ; aucune exposition d'id séquentiel. |
| DA-04 | Chiffrement applicatif des champs sensibles, empreintes HMAC pour l'égalité. |
| DA-05 | Pas d'API REST en v1 ; toute interaction via Livewire/HTTP web. |
| DA-06 | Files en base, cron ; pas de dépendance à Redis. |
| DA-07 | Textes et libellés en français (`lang/fr`), code en anglais ou français métier selon STANDARDS. |
| DA-08 | GitHub uniquement en fin de projet, après recette. |

## 8. Matrice de traçabilité

| Exigence | BM | RG | Audit |
|---|---|---|---|
| EX-AUT-01..06 | BM-001..003 | RG-001..003, 006..008 | SEC-C2, C3, E3, M7 ; ARC-S2, S3, S4, S8 |
| EX-REF-01..04 | BM-004 | RG-010, 011 | ARC §3.2 |
| EX-PAI-01..05 | BM-003 | RG-012, 013 | ARC §3.2, SEC-M7 |
| EX-VIC-01..08 | BM-005, 008, 016 | RG-004, 014..016, 025, 026 | SEC-C4, E4, E5, M5 ; ARC-S5 |
| EX-CAS-01..08 | BM-006..008 | RG-020..025 | ARC §3.3 ; SEC-C1, C4 |
| EX-CHT / NTF | BM-009, 010 | RG-030..032 | SEC-M6 |
| EX-RAP / DSH | BM-011, 012 | RG-033, 034 | ARC §3.2 ; SEC-E4 |
| EX-JRN | BM-013 | RG-040 | SEC-M4, M5 |
| EX-PAR / PWA | BM-014, 015 | RG-045 | FSE-S10, SEC-M8, ARC §4 |
| EX-CNF | BM-016 | RG-041, 042 | SEC-M5 |
| EX-SEC-01..09 | BM-001 | — | SEC-C1, C5, E1, E2, E6, E7, M1 ; ARC-S1, S6, S7, S9 |
| EX-ARC / IMP | BM-017 | RG-043, 044 | SEC §5 ; ARC §2.3, §5 |
