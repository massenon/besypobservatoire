# Glossaire

## Termes métier
| Terme | Définition | Remarque / table |
|---|---|---|
| **BESYP** | Bénin Synergies PLUS, association éditrice de l'Observatoire. | Nom légal dans les pages légales. |
| **EYA** | Nom de l'application legacy (PWA « EYA – BESYPO Observatoire National »). | Reprise sous le nom de produit à confirmer. |
| **Observatoire** | Dispositif national de recensement et de suivi des cas de violences. | |
| **Super admin** | Compte technique et de gouvernance : tous droits, gère les admins, la config, l'audit. | Rôle `super_admin`. |
| **Admin** | Responsable de l'Observatoire : valide les pairs, gère référentiels, victimes, cas, rapports. | Rôle `admin`. |
| **Pair** (pair-aidant) | Intervenant de terrain qui accueille des victimes, déclare et suit **ses** cas. Ne voit que son périmètre. | Rôle `pair` ; table `users`. |
| **Victime / bénéficiaire** | Personne ayant subi une violence et accompagnée. Fiche administrative, **sans login** en v1. | Table `victimes` (legacy `profile`). |
| **Accès limité (victime)** | Compte optionnel futur pour la victime (chat, suivi). Hors périmètre v1. | Voir questions ouvertes. |
| **Cas** | Déclaration d'un événement de violence concernant une victime, saisie par un pair. | Table `cas`. |
| **Numéro de cas** | Identifiant public lisible `CAS-AAAA-NNNNNN`, unique, non devinable seul. | Remplace `CAS#`+rand. |
| **Suivi** | Entrée datée de l'accompagnement d'un cas : qualification, action, observation. | Table `suivis` (legacy `suivicas`). |
| **Qualification** | Appréciation professionnelle de la situation (texte). | |
| **Statut de cas** | `ouvert`, `en_cours`, `clos`, `archive` (absent du legacy : ajout). | À valider. |
| **Violence (type de)** | Nature : morale, physique, sexuelle, verbale… Référentiel géré par l'admin. | Table `types_violence`. |
| **Catégorie** | Contexte du cas : rejet familial, rejet au travail… Référentiel. | Table `categories`. |
| **Type de service** | Service rendu : Information utile, Écoute et conseils, Consultation. | Enum (plusieurs valeurs possibles à terme). |
| **Consentement** | Accord explicite de la victime à l'enregistrement de ses données. **Obligatoire** pour créer un cas. | `consentement_at`, `consentement_par`. |
| **Journal d'activité** | Trace des actions sensibles (qui, quoi, quand, sur quoi). | spatie/activitylog. |
| **Rapport** | Statistiques agrégées (par mois, sexe, pair, violence, catégorie, service). | Jamais de donnée nominative. |
| **Export** | Fichier XLSX/CSV/PDF généré **côté serveur**, permissionné et journalisé. | |
| **Verrouillage de session** | Écran demandant le mot de passe après inactivité, sans perdre le travail. | Voir THREESTEP. |
| **Suppression logique** | `deleted_at` renseigné ; restes conservés, purge planifiée. | SoftDeletes. |
| **Anonymisation** | Remplacement des données personnelles par des valeurs neutres. | Notifications, exports de stats. |

## Termes techniques
| Terme | Définition |
|---|---|
| **Livewire 4** | Composants PHP réactifs rendus en Blade. |
| **`wire:navigate`** | Navigation SPA-like de Livewire (remplacement du corps de page, préchargement au survol). |
| **Alpine.js** | Micro-framework JS pour l'état local de l'UI (menus, onglets). |
| **Fortify** | Backend d'authentification sans vue (login, inscription, reset, 2FA). |
| **spatie/permission** | Rôles et permissions en base. |
| **Policy** | Classe d'autorisation par modèle (`CasPolicy`). |
| **Portée (scope)** | Restriction automatique d'une requête au périmètre de l'utilisateur. |
| **IDOR** | Accès à un objet d'autrui en changeant un identifiant dans l'URL. |
| **Toast** | Notification éphémère non bloquante (SweetAlert2). |
| **Offcanvas** | Panneau latéral coulissant (formulaires, détails). |
| **KPI** | Indicateur clé affiché en carte. |
| **Token** | Variable de design (couleur, espacement) : `--violet`, `--radius`… |
| **LCP / CLS / INP / TBT** | Métriques Web Vitals / Lighthouse. |
| **N+1** | Requête répétée par ligne ; corrigée par eager loading. |
| **2FA / TOTP** | Second facteur par code temporaire d'une application d'authentification. |
| **Throttle** | Limitation de débit (`RateLimiter`). |
