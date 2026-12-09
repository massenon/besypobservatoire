# BASE_DE_DONNEES : modélisation cible, migrations, seeders et import legacy

Projet **besypo-laravel**. Version 1.0, 7 décembre 2026. Décision client : **architecture de base optimale** (le schéma legacy n'est pas conservé) ; les données existantes migrent par seeders et commande d'import. Sources : audit d'architecture §2 (modèle déduit du code, **aucun dump disponible**), audit de sécurité. Exigences : [SRS.md](SRS.md) ; règles : [BRS.md](BRS.md).

## Sommaire
1. [Principes de modélisation](#1-principes-de-modélisation)
2. [ERD (Mermaid)](#2-erd-mermaid)
3. [Énumérations](#3-énumérations)
4. [Dictionnaire de données](#4-dictionnaire-de-données)
5. [Chiffrement et empreintes](#5-chiffrement-et-empreintes)
6. [Index et contraintes](#6-index-et-contraintes)
7. [Suppression logique et rétention](#7-suppression-logique-et-rétention)
8. [Migrations ordonnées](#8-migrations-ordonnées)
9. [Seeders](#9-seeders)
10. [Plan d'import des données legacy](#10-plan-dimport-des-données-legacy)
11. [Traçabilité](#11-traçabilité)

Aucune valeur secrète n'apparaît ici ; les identifiants de la base legacy (nom, utilisateur, mot de passe) ne sont pas recopiés ([masqué]).

---

## 1. Principes de modélisation

| Principe | Application | Audit |
|---|---|---|
| Un seul modèle d'utilisateur | `users` (personnel) remplace `admin` ; la victime n'a pas de compte (fusion des trois modèles `admin`, `users`, `profile`) | SEC §5 dette |
| Rôles hors table | `spatie/laravel-permission` remplace `type_admin` ('pair', 'guest', '') | SEC-C3 |
| Identifiants publics non devinables | Clé primaire `bigint unsigned` interne + colonne `ulid` unique exposée dans les URL | SEC-C4 |
| Intégrité par la base | Clés étrangères `RESTRICT`/`SET NULL` explicites, `UNIQUE`, `CHECK` MySQL 8 | ARC §2.3 |
| Données sensibles chiffrées | Casts `encrypted` + empreintes HMAC pour recherche exacte | SEC-E4 |
| Valeurs métier en référentiels | Tables pour les listes administrables ; enums PHP pour les états | ARC §2.1 |
| Historique exploitable | `timestamps`, `SoftDeletes`, journal `activity_log`, `legacy_id` conservé pour parité | SEC-M4 |
| Noms | Tables et colonnes en français métier, `snake_case`, pluriel (`cas` invariable, modèle `Cas` avec `$table` explicite) ; colonnes techniques Laravel inchangées | DA-07 |
| Charset | `utf8mb4` / `utf8mb4_unicode_ci`, InnoDB | — |

## 2. ERD (Mermaid)

```mermaid
erDiagram
  USERS ||--o{ VICTIMES : "pair_referent_id"
  USERS ||--o{ CAS : "pair_responsable_id"
  USERS ||--o{ SUIVIS_CAS : "auteur_id"
  USERS ||--o| DEMANDES_ACCES : "user_id"
  USERS ||--o{ INVITATIONS : "user_id"
  USERS ||--o{ CONVERSATION_PARTICIPANTS : "user_id"
  USERS ||--o{ EXPORTS : "user_id"
  VICTIMES ||--o{ CAS : "victime_id"
  VICTIMES ||--o{ CONSENTEMENTS : "victime_id"
  TEXTES_CONSENTEMENT ||--o{ CONSENTEMENTS : "texte_id"
  CATEGORIES_CAS ||--o{ CAS : "categorie_id"
  TYPES_VIOLENCE ||--o{ CAS : "type_violence_id"
  CAS ||--o{ CAS_TYPES_SERVICE : "cas_id"
  TYPES_SERVICE ||--o{ CAS_TYPES_SERVICE : "type_service_id"
  CAS ||--o{ SUIVIS_CAS : "cas_id"
  CAS ||--o{ CONVERSATIONS : "cas_id"
  VICTIMES ||--o{ CONVERSATIONS : "victime_id (archive)"
  CONVERSATIONS ||--o{ CONVERSATION_PARTICIPANTS : "conversation_id"
  CONVERSATIONS ||--o{ MESSAGES : "conversation_id"
  USERS ||--o{ MESSAGES : "user_id"
  VICTIMES ||--o{ PIECES_JOINTES : "morph attachable"
  CAS ||--o{ PIECES_JOINTES : "morph attachable"
  VICTIMES ||--o{ DEMANDES_DROITS : "victime_id"
  USERS ||--o{ DEMANDES_DROITS : "traite_par_id"
  IMPORT_RUNS ||--o{ IMPORT_MAPPINGS : "run_id"
  IMPORT_RUNS ||--o{ IMPORT_ANOMALIES : "run_id"

  USERS { bigint id PK
    char ulid UK
    string email UK
    string telephone UK
    enum statut
    timestamp last_seen_at
    text two_factor_secret
    bigint legacy_id }
  VICTIMES { bigint id PK
    char ulid UK
    string code UK
    bigint pair_referent_id FK
    text nom_chiffre
    text prenom_chiffre
    char telephone_hash
    char email_hash
    enum genre
    smallint annee_naissance
    bigint legacy_id }
  CONSENTEMENTS { bigint id PK
    bigint victime_id FK
    bigint texte_id FK
    bool accorde
    enum moyen_recueil
    bigint recueilli_par_id FK
    timestamp recueilli_le }
  CAS { bigint id PK
    char ulid UK
    string numero UK
    bigint victime_id FK
    bigint pair_responsable_id FK
    bigint categorie_id FK
    bigint type_violence_id FK
    enum statut
    date date_faits
    time heure_faits
    longtext recit_chiffre
    bigint legacy_id }
  SUIVIS_CAS { bigint id PK
    bigint cas_id FK
    bigint auteur_id FK
    string qualification
    text action_chiffree
    text suivi_chiffre
    timestamp date_suivi
    bool masque }
  CATEGORIES_CAS { bigint id PK
    string libelle UK
    string slug UK
    bool actif
    bigint legacy_id }
  TYPES_VIOLENCE { bigint id PK
    string libelle UK
    string slug UK
    bool actif
    bigint legacy_id }
  TYPES_SERVICE { bigint id PK
    string libelle UK
    string slug UK
    bool actif }
  CAS_TYPES_SERVICE { bigint cas_id FK
    bigint type_service_id FK }
  CONVERSATIONS { bigint id PK
    enum type
    bigint cas_id FK
    bigint victime_id FK }
  CONVERSATION_PARTICIPANTS { bigint conversation_id FK
    bigint user_id FK }
  MESSAGES { bigint id PK
    bigint conversation_id FK
    bigint user_id FK
    text contenu_chiffre
    timestamp lu_le }
  PIECES_JOINTES { bigint id PK
    string attachable_type
    bigint attachable_id
    string chemin
    string mime
    int taille
    char sha256 }
  DEMANDES_DROITS { bigint id PK
    bigint victime_id FK
    enum type
    enum statut
    date echeance_le }
  DEMANDES_ACCES { bigint id PK
    bigint user_id FK
    enum decision }
  INVITATIONS { bigint id PK
    bigint user_id FK
    char jeton_hash UK }
  TEXTES_CONSENTEMENT { bigint id PK
    string version UK }
  EXPORTS { bigint id PK
    bigint user_id FK
    string rapport }
  PARAMETRES { string cle PK
    text valeur
    bool chiffre }
  IMPORT_RUNS { bigint id PK
    enum statut }
  IMPORT_MAPPINGS { bigint id PK
    bigint run_id FK
    string table_legacy
    bigint id_legacy
    string modele_type
    bigint modele_id
    char empreinte }
  IMPORT_ANOMALIES { bigint id PK
    bigint run_id FK
    string code }
```

Tables Laravel/paquets non dessinées : `password_reset_tokens`, `sessions`, `cache`, `cache_locks`, `jobs`, `job_batches`, `failed_jobs`, `notifications`, `roles`, `permissions`, `model_has_roles`, `model_has_permissions`, `role_has_permissions`, `activity_log` (relation morphe vers `users` et les modèles métier). Autres tables : `sequences_numeros`, `archives_activite_legacy`.

## 3. Énumérations

Implémentées en **enums PHP** (`app/Domain/Enums`) et colonnes `ENUM`/`VARCHAR + CHECK`. Valeurs en minuscules sans accent.

| Enum | Valeurs | Remarque |
|---|---|---|
| `StatutUtilisateur` | `en_attente`, `actif`, `suspendu`, `archive` | RG-002 |
| `RoleUtilisateur` (spatie) | `super_admin`, `admin`, `pair` | `guest` supprimé (Q-03) ; pas de rôle victime ni modérateur |
| `Genre` | `masculin`, `feminin`, `autre`, `non_precise` | Legacy : `Masculin`, `Feminin` |
| `SituationMatrimoniale` | `celibataire`, `marie`, `divorce`, `veuf`, `union_libre`, `non_precise` | Valeurs legacy libres : à confirmer par le dump |
| `StatutCas` | `ouvert`, `en_attente`, `en_cours`, `transmis`, `oriente`, `perdu_de_vue`, `abandonne`, `clos` | RG-022, Q-11 (liste validée par l'utilisateur, à confirmer par l'observatoire). Finalité : `StatutCas::finalite()` ; **finaux** = `perdu_de_vue`, `abandonne`, `clos` ; intermédiaires = les autres (D-44) |
| `MoyenRecueil` | `oral`, `ecrit`, `autre` | RG-015 |
| `TypeConversation` | `interne`, `cas`, `archive_victime` | RG-030, Q-08 ; chat **interne au personnel** (admins et pairs), jamais avec la victime ; `archive_victime` = import de l'historique uniquement |
| `TypeDroit` | `acces`, `rectification`, `effacement`, `opposition` | RG-042 |
| `StatutDroit` | `recue`, `en_cours`, `traitee`, `refusee` | — |
| `FormatExport` | `xlsx`, `csv`, `pdf` | RG-034 |
| `StatutImport` | `en_cours`, `termine`, `echoue`, `annule` | — |
| `GraviteAnomalie` | `info`, `avertissement`, `erreur` | — |

## 4. Dictionnaire de données

Légende : PK clé primaire, FK clé étrangère, UK unique, IDX index, NN not null, **[C]** champ chiffré (`encrypted`), **[H]** empreinte HMAC, SD suppression logique. Toutes les tables métier ont `created_at`, `updated_at`.

### 4.1 `users` (personnel : admin et pairs), remplace `admin`
| Colonne | Type | Contraintes | Description |
|---|---|---|---|
| id | bigint unsigned | PK auto | Interne |
| ulid | char(26) | UK NN | Identifiant public |
| prenom, nom | varchar(100) | NN | |
| email | varchar(190) | UK NN | Identifiant de connexion |
| email_verified_at | timestamp | null | |
| telephone | varchar(20) | UK null | E.164 |
| password | varchar(255) | null | Null tant que l'invitation n'est pas acceptée |
| statut | enum `StatutUtilisateur` | NN, défaut `en_attente`, IDX | RG-002 |
| genre | enum `Genre` | NN défaut `non_precise` | |
| ville, pays | varchar(100) | null, pays défaut « Bénin » | |
| adresse | text | null [C] | |
| photo_chemin | varchar(255) | null | Disque privé |
| two_factor_secret, two_factor_recovery_codes | text | null (chiffrés par Fortify) | |
| two_factor_confirmed_at | timestamp | null | |
| engagement_version, engagement_accepte_le | varchar(20), timestamp | null | Engagement de confidentialité |
| last_seen_at | timestamp | null, IDX | Remplace `admin.status` « en ligne » |
| connexions_echouees | smallint unsigned | NN défaut 0 | |
| verrouille_jusqua | timestamp | null | RG-006 |
| remember_token | varchar(100) | null | |
| legacy_id | bigint unsigned | null, UK | `admin.id_admin` |
| deleted_at | timestamp | SD | |

### 4.2 `invitations` et `demandes_acces`
`invitations` : `id` PK, `user_id` FK→users CASCADE IDX, `jeton_hash` char(64) UK (SHA-256 du jeton), `expire_le` timestamp NN (72 h), `utilise_le` null (usage unique), `cree_par_id` FK→users SET NULL, `created_at`.
`demandes_acces` : `id` PK, `user_id` FK→users CASCADE UK (compte `en_attente` créé), `organisation` varchar(150), `message` text, `ip_hash` char(64) NN (HMAC de l'IP, pas d'IP en clair), `decision` enum(`en_attente`,`approuvee`,`refusee`) IDX, `decide_par_id` FK SET NULL, `decide_le`, `motif_refus` varchar(255).

### 4.3 Référentiels : `categories_cas`, `types_violence`, `types_service`
Structure identique.
| Colonne | Type | Contraintes | Description |
|---|---|---|---|
| id | bigint | PK | |
| libelle | varchar(120) | UK NN | Unicité insensible à la casse (collation `_ci`) |
| slug | varchar(140) | UK NN | Stable |
| description | varchar(500) | null | |
| couleur | varchar(7) | null | Jeton design |
| ordre | smallint unsigned | NN défaut 0 | |
| actif | boolean | NN défaut 1, IDX | |
| legacy_id | bigint unsigned | null, UK | `category.id_category` / `violence_type.id_violence_type` ; absent pour `types_service` |

Pas de suppression physique si utilisé (RG-010) ; pas de SoftDeletes (désactivation).

### 4.4 `victimes` (remplace `profile` + `users` côté victime), SD
| Colonne | Type | Contraintes | Description |
|---|---|---|---|
| id | bigint | PK | |
| ulid | char(26) | UK NN | |
| code | varchar(20) | UK NN | `VIC-AAAA-NNNNN` (RG-014) |
| pair_referent_id | bigint | FK→users RESTRICT NN, IDX | `profile.id_pair`, sinon compte « Non affecté » |
| prenom, nom | text | NN [C] | |
| nom_hash | char(64) | IDX null [H] | Recherche exacte |
| genre | enum `Genre` | NN | |
| date_naissance | text | null [C] | |
| annee_naissance | smallint unsigned | null, IDX | Statistiques (tranches d'âge) |
| situation_matrimoniale | enum | NN défaut `non_precise` | |
| profession | varchar(120) | null | |
| telephone | text | null [C] | |
| telephone_hash | char(64) | IDX null [H] | Doublons |
| email | text | null [C] | |
| email_hash | char(64) | IDX null [H] | |
| pays, ville, region | varchar(100) | null, IDX sur ville et region | |
| adresse | text | null [C] | |
| photo_chemin | varchar(255) | null | Disque privé, facultatif |
| orientation_identite | text | null [C] | **Désactivé par défaut** (Q-05, RG-016) |
| consentement_actif | boolean | NN défaut 0, IDX | Dérivé du dernier consentement |
| a_verifier | boolean | NN défaut 0 | Marqueur d'import |
| anonymise_le | timestamp | null | Irréversible |
| retention_jusqua | date | null, IDX | |
| motif_suppression | varchar(255) | null | RG-025 |
| legacy_id | bigint unsigned | null, UK | `profile.id_profil` |
| deleted_at | timestamp | SD | |

### 4.5 `textes_consentement` et `consentements`
`textes_consentement` : `id`, `version` varchar(20) UK, `contenu` mediumtext, `publie_le`, `actif`, `created_by_id` FK SET NULL.
`consentements` (append-only) : `id`, `victime_id` FK→victimes CASCADE IDX, `texte_id` FK→textes_consentement RESTRICT, `accorde` boolean NN (un retrait = nouvelle ligne `accorde=0`), `partage_autorise` boolean défaut 0, `moyen_recueil` enum, `recueilli_par_id` FK→users SET NULL, `recueilli_le` timestamp NN, `source` enum(`application`,`import_legacy`) (l'import marque un consentement non démontré à régulariser), `created_at`.

### 4.6 `cas`, SD
| Colonne | Type | Contraintes | Description |
|---|---|---|---|
| id | bigint | PK | |
| ulid | char(26) | UK NN | |
| numero | varchar(20) | UK NN | `CAS-AAAA-NNNNN` (RG-020) |
| numero_legacy | varchar(30) | null, IDX | `cas.number_cas` d'origine (non unique) |
| victime_id | bigint | FK→victimes RESTRICT NN, IDX | |
| pair_responsable_id | bigint | FK→users RESTRICT NN, IDX | |
| categorie_id | bigint | FK→categories_cas RESTRICT NN | |
| type_violence_id | bigint | FK→types_violence RESTRICT NN | |
| statut | enum `StatutCas` | NN défaut `ouvert`, IDX, CHECK MySQL `cas_statut_valide` | RG-022, D-44 |
| priorite | enum(`normale`,`haute`,`urgente`) | NN défaut `normale` | Could |
| date_faits | date | NN, IDX | `cas.date_cas` |
| heure_faits | time | null | `cas.time_cas` |
| lieu | varchar(150) | null | |
| recit | longtext | NN [C] | `cas.message_cas` |
| danger_imminent | boolean | NN défaut 0, IDX | Phase 5 : indicateur de sécurité immédiate |
| sans_consentement | boolean | NN défaut 0, IDX | Phase 5 bis (D-46) : au moins une dérogation au consentement a été enregistrée |
| mesures_protection | text | null [C] | Phase 5 : mesures de protection mises en place |
| signalement | text | null [C] | Phase 5 : trace JSON (date, autorité, référence, auteur), admin seulement |
| ouvert_le | timestamp | NN | |
| clos_le | timestamp | null, IDX | Date d'entrée dans un statut final (clos, perdu de vue, abandonné) ; remise à null à la réouverture |
| derniere_activite_le | timestamp | null, IDX | Relances |
| motif_suppression | varchar(255) | null | |
| legacy_id | bigint unsigned | null, UK | `cas.id_cas` |
| deleted_at | timestamp | SD | |

CHECK MySQL : `statut IN (huit valeurs)` (`cas_statut_valide`) ; l'ancien CHECK `clos_le IS NULL OR statut = 'clos'` est retiré (ADR-039 : la finalité est un paramètre du code). La règle « date des faits ≤ aujourd'hui » est en validation.
Pivot `cas_types_service` : `cas_id` FK CASCADE, `type_service_id` FK RESTRICT, PK composite.

### 4.7 `suivis_cas`, append-only
`id`, `ulid` UK, `cas_id` FK→cas CASCADE IDX, `auteur_id` FK→users SET NULL (null pour historique importé), `date_suivi` timestamp NN, `qualification` varchar(255), `action` text [C], `suivi` text [C], `statut_apres` enum StatutCas null (CHECK `suivis_cas_statut_valide`), `rectifie_suivi_id` FK→suivis_cas SET NULL, `masque` boolean défaut 0, `sans_consentement` boolean défaut 0 (D-46), `motif_masquage` varchar(255), `legacy_id` UK (`suivicas.id_suivicas`). CHECK : `action IS NOT NULL OR suivi IS NOT NULL`. Index `(cas_id, date_suivi)`.

### 4.7 bis Attribution des cas et dérogations au consentement (phase 5 bis)
- `attributions_cas` (ajout seul, D-45) : `id`, `ulid` UK, `cas_id` FK→cas CASCADE, `de_pair_id` / `vers_pair_id` / `attribue_par_id` FK→users SET NULL, `motif` text NN [C], `created_at`. Index `(cas_id, created_at)`.
- `motifs_sans_consentement` (référentiel administrable, D-46) : mêmes colonnes que les autres référentiels (`libelle` UK, `slug` UK, `description`, `couleur`, `ordre`, `actif`), sans `legacy_id`.
- `derogations_consentement` (ajout seul, D-46) : `id`, `ulid` UK, `cas_id` FK→cas CASCADE, `suivi_id` FK→suivis_cas SET NULL (null = déclaration du cas), `motif_id` FK→motifs_sans_consentement RESTRICT, `auteur_id` FK→users SET NULL, `commentaire` text NN [C], `created_at`. Index `(cas_id, created_at)`.

### 4.8 Messagerie
`conversations` : `id`, `ulid` UK, `type` enum NN, `cas_id` FK→cas SET NULL, `victime_id` FK→victimes SET NULL (archives), `sujet` varchar(150), `dernier_message_le` IDX.
`conversation_participants` : `conversation_id` FK CASCADE, `user_id` FK CASCADE, `dernier_lu_le`, PK composite.
`messages` : `id`, `conversation_id` FK CASCADE, `user_id` FK→users SET NULL (null si de la victime, archives), `de_victime` boolean défaut 0, `contenu` text NN [C], `lu_le` null, `masque` boolean, `legacy_id` UK (`chat_message_id`), `created_at` (`chat_time`). Index `(conversation_id, created_at)` (pagination par curseur) et `(user_id, lu_le)`.

### 4.9 `pieces_jointes` (polymorphe)
`id`, `ulid` UK, `attachable_type` varchar(60) (morph map : `victime`, `cas`, `user`), `attachable_id`, `nom_original` varchar(255) [C] (jamais utilisé comme chemin), `chemin` varchar(255) UK (disque privé, nom généré), `mime` varchar(100) (MIME réel), `taille` int unsigned (≤ 5 Mo), `sha256` char(64) IDX, `type` enum(`photo`,`document`), `ajoute_par_id` FK SET NULL, `deleted_at` SD. Index `(attachable_type, attachable_id)`.

### 4.10 `parametres`, `sequences_numeros`, `demandes_droits`, `exports`
- `parametres` : `cle` varchar(100) PK, `groupe` varchar(40) IDX, `valeur` text, `chiffre` boolean, `type` enum(`texte`,`entier`,`booleen`,`json`), `updated_by_id` FK SET NULL, `updated_at`. Remplace `system_setting` ; aucun secret SMTP ici (`.env`).
- `sequences_numeros` : `type` (`CAS`, `VIC`, `DRT`), `annee`, `dernier` ; PK `(type, annee)` ; incrément par `SELECT … FOR UPDATE` dans la transaction de création.
- `demandes_droits` : `id`, `reference` UK (`DRT-AAAA-NNN`), `victime_id` FK SET NULL, `type`, `statut`, `recue_le`, `echeance_le` (J+30, IDX), `traite_par_id` FK SET NULL, `identite_verifiee` boolean, `notes` text [C], `traitee_le`, `preuve_chemin`.
- `exports` : `id`, `ulid`, `user_id` FK, `rapport` varchar(60), `format`, `filtres` json, `lignes` int, `chemin` null, `expire_le`, `telecharge_le`, `created_at`.

### 4.11 `archives_activite_legacy` (lecture seule)
`id`, `auteur_id` FK→users SET NULL, `texte` text [C] (ancien `logs.activity`, contient parfois des noms), `date_activite` null, `legacy_id` UK. Séparée de `activity_log` pour ne pas polluer le journal moderne.

### 4.12 Tables d'import
- `import_runs` : `id`, `ulid`, `statut`, `options` json, `source_empreinte` char(64) (SHA-256 du dump), `anonymise` boolean, `environnement`, `debut`, `fin`, `rapport` json, `lance_par`.
- `import_mappings` : `id`, `run_id` FK RESTRICT, `table_legacy` varchar(40), `id_legacy` bigint unsigned, `modele_type`, `modele_id`, `empreinte` char(64) ; UK `(table_legacy, id_legacy)`, IDX `(modele_type, modele_id)`.
- `import_anomalies` : `id`, `run_id` FK CASCADE, `table_legacy`, `id_legacy`, `code` varchar(40), `gravite` enum, `message` varchar(500) (sans donnée personnelle), `donnees` json (clés seulement), `resolue` boolean, `resolue_par_id`.

### 4.13 Tables des paquets
`roles`, `permissions` (guard `web`), pivots spatie ; `activity_log` (spatie + colonnes ajoutées `ip` varchar(45), `route` varchar(120)) ; `notifications` (`data` ne contient jamais de donnée de victime) ; `sessions` (driver base, `user_id` indexé) ; `password_reset_tokens` (jeton haché, 60 min) ; `jobs`, `failed_jobs`, `cache`.

### 4.14 Écarts de la phase 2 par rapport au dictionnaire ci-dessus
- `victimes` : `orientation_identite` est scindée en `orientation_sexuelle` et `identite_genre` (chiffrées, jamais conservées pour un mineur) ; ajout de `tranche_age` (moins_15, 15_17, 18_plus, non_precise), `representant_legal` et `contexte_protection` (JSON chiffré, mineurs).
- `consentements` : ajout de `donnees_sensibles_autorise` (consentement distinct pour l'orientation et l'identité de genre). `textes_consentement` : ajout de `type` (standard, mineur, legacy) ; un texte publié est immuable.
- `users` : ajout de `formation_mineurs_validee_le`. `import_mappings` : ajout de `modele_cree` (faux = ligne fusionnée) ; les objets dérivés (compte « Non affecté », conversations, texte legacy) y figurent sous `table_legacy` préfixé par `~`.
- `suivis_cas` et `messages` : en ajout seul (garde au niveau du modèle, valable aussi pour un super administrateur). Contraintes CHECK : MySQL uniquement.
- Seuils d'âge : paramètres `victimes.age_majorite` (18) et `victimes.age_jeune_enfant` (15), valeurs PROVISOIRES à fixer par le juriste.

### 4.15 Écarts de la phase 7 (rapports et exports)
- `exports` (créée en phase 2, migration 17) : migration `2026_12_12_000001` ajoute les index `exports_expire_le_idx` (purge horaire) et `exports_user_created_idx` (`user_id`, `created_at`). Colonnes inchangées : `rapport` contient `rapport.<onglet>` (`rapport.general`, `rapport.mois-sexe`, `rapport.pair`, `rapport.violence`, `rapport.categorie`, `rapport.service`) ou `liste.cas`, `liste.victimes`, `liste.pairs` ; `filtres` ne contient jamais de donnée personnelle (année, mois, dates, ULID de pair, identifiants de référentiel, drapeau `donnees_sensibles`) ; `chemin` est remis à NULL après le téléchargement ou l'expiration ; la ligne est conservée (trace).
- Aucune table de synthèse : les rapports sont des agrégats SQL à la demande (ADR-043). Index utilisés : `cas(date_faits)`, `cas(pair_responsable_id)`, `victimes(pair_referent_id, created_at)`.

## 5. Chiffrement et empreintes

| Champ | Table | Protection | Recherche |
|---|---|---|---|
| prénom, nom | victimes | `encrypted` | `nom_hash` (HMAC-SHA256 de `prenom|nom` normalisé : minuscules, sans accents), égalité exacte |
| téléphone, e-mail | victimes | `encrypted` | `telephone_hash`, `email_hash` (doublons) |
| date de naissance, adresse, orientation/identité | victimes | `encrypted` | Aucune ; `annee_naissance` en clair pour statistiques |
| récit, action, suivi | cas, suivis_cas | `encrypted` | Aucune (pas de plein texte, décision de sécurité) |
| contenu | messages | `encrypted` | Aucune |
| nom_original | pieces_jointes | `encrypted` | — |
| notes | demandes_droits | `encrypted` | — |
| adresse | users | `encrypted` | — |
| 2FA | users | chiffré par Fortify | — |
| texte legacy | archives_activite_legacy | `encrypted` | — |

- Clé des empreintes : `BESYPO_HASH_KEY` (valeur [masqué], `.env`), distincte d'`APP_KEY`.
- Un champ chiffré n'est ni triable ni filtrable en SQL : tri par code, date ou ville ; recherche par nom = saisie complète. Compromis à valider en recette.
- Rotation : commande `besypo:rechiffrer` (lecture ancienne clé, écriture nouvelle, par lots).

## 6. Index et contraintes

Toutes les clés étrangères sont indexées. Index composés :
| Table | Index | Usage |
|---|---|---|
| users | `(statut, last_seen_at)` ; UK `email`, `telephone`, `ulid`, `legacy_id` | Listes de pairs |
| victimes | `(pair_referent_id, created_at)` ; `ville`, `region`, `annee_naissance` ; hashes ; `deleted_at` | Périmètre pair, filtres, doublons |
| cas | `(pair_responsable_id, statut)` ; `sans_consentement` ; `(statut, date_faits)` ; `(categorie_id, date_faits)` ; `(type_violence_id, date_faits)` ; `victime_id` ; `derniere_activite_le` | Listes, rapports, relances |
| suivis_cas | `(cas_id, date_suivi)` | Chronologie |
| messages | `(conversation_id, created_at)` ; `(user_id, lu_le)` | Fil, non-lus |
| pieces_jointes | `(attachable_type, attachable_id)` | Fiches |
| activity_log | `(subject_type, subject_id)`, `(causer_type, causer_id)`, `(log_name, created_at)` | Journal |
| consentements | `(victime_id, recueilli_le)` | Dernier consentement |

Les clés étrangères `RESTRICT` empêchent la suppression d'un référentiel, d'un pair ou d'une victime ayant des dépendances (RG-010, RG-013).

## 7. Suppression logique et rétention

| Table | SoftDeletes | Purge définitive | Anonymisation |
|---|---|---|---|
| users | Oui | Jamais (journal) ; archivage | Identité neutralisée sur effacement demandé |
| victimes | Oui | Commande de rétention après `retention_jusqua` | Champs [C] et hashes remplacés irréversiblement, `anonymise_le` renseigné ; cas conservés sans lien identifiant |
| cas | Oui | Après rétention | Récit et suivis effacés |
| suivis_cas | Non (cascade par cas) | Avec le cas | — |
| pieces_jointes | Oui | Fichier physique supprimé avec la ligne | — |
| messages | Non | 24 mois après dernière activité (paramétrable) | — |
| activity_log | Non | 12 mois (accès), 24 mois (activité) | — |
| exports | Non | Fichier supprimé à 24 h, ligne conservée 12 mois | — |

`retention_jusqua` = `clos_le` du dernier cas + durée (RG-041, Q-06), recalculé à chaque clôture/réouverture.

## 8. Migrations ordonnées

Fichiers à créer dans `database/migrations/` (préfixe `2026_12_08_0000NN_`). Chacune est réversible ; aucune n'exécute de requête destructrice sur des données existantes en production.

| N° | Fichier | Contenu |
|---|---|---|
| 01 | `create_users_table` | `users`, `password_reset_tokens`, `sessions` (colonnes §4.1, 2FA Fortify) |
| 02 | `create_cache_and_jobs_tables` | `cache`, `cache_locks`, `jobs`, `job_batches`, `failed_jobs` |
| 03 | `create_permission_tables` | Tables spatie (publiées) |
| 04 | `create_activity_log_table` | Table spatie + `ip`, `route` |
| 05 | `create_notifications_table` | Table Laravel |
| 06 | `create_parametres_table` | `parametres` |
| 07 | `create_sequences_numeros_table` | `sequences_numeros` |
| 08 | `create_referentiels_tables` | `categories_cas`, `types_violence`, `types_service` |
| 09 | `create_invitations_et_demandes_acces_tables` | `invitations`, `demandes_acces` |
| 10 | `create_textes_consentement_table` | `textes_consentement` |
| 11 | `create_victimes_table` | `victimes` + index et hashes |
| 12 | `create_consentements_table` | `consentements` |
| 13 | `create_cas_table` | `cas` + CHECK |
| 14 | `create_cas_types_service_table` | Pivot |
| 15 | `create_suivis_cas_table` | `suivis_cas` + CHECK |
| 16 | `create_pieces_jointes_table` | `pieces_jointes` |
| 17 | `create_conversations_tables` | `conversations`, `conversation_participants`, `messages` |
| 23 | `2026_12_11_000001_phase6_messagerie_et_notifications` | Unicité de `conversations.cas_id` (une conversation par cas) ; `messages.masque_par_id`, `masque_le`, `masque_motif` (chiffré) ; table `preferences_notifications` (`user_id`, `code`, `base`, `mail`, UK `(user_id, code)`) ; `cas.dernier_rappel_le` ; index `(user_id, conversation_id)` |
| 18 | `create_demandes_droits_table` | `demandes_droits` |
| 19 | `create_exports_table` | `exports` |
| 20 | `create_archives_activite_legacy_table` | `archives_activite_legacy` |
| 21 | `create_import_tables` | `import_runs`, `import_mappings`, `import_anomalies` |
| 22 | `add_indexes_de_performance` | Ajustements d'index ultérieurs (les index de base sont créés avec les tables) |

Clés étrangères créées après les tables parentes. Le squelette contient déjà des migrations Laravel par défaut (users, cache, jobs) : elles sont remplacées/adaptées par 01 et 02 avant toute exécution partagée.

## 9. Seeders

| Seeder | Environnements | Contenu |
|---|---|---|
| `RolesAndPermissionsSeeder` | tous | Rôles `admin`, `pair` ; permissions par domaine (`victimes.voir-tous`, `victimes.voir-siens`, `victimes.creer`, `victimes.modifier`, `victimes.supprimer`, `cas.*`, `suivis.*`, `pairs.*`, `referentiels.*`, `rapports.voir`, `rapports.exporter`, `export.donnees-sensibles`, `parametres.gerer`, `journal.voir`, `droits.gerer`, `messages.*`). Matrice complète dans `ROLES_ET_PERMISSIONS.md`. Idempotent (`firstOrCreate`), vide le cache de permissions. |
| `ReferentielsSeeder` | tous | Types de service : « Informations utiles », « Écoute et conseils », « Consultations ». Catégories : « Rejet au travail », « Rejet familial ». Types de violence : morale, physique, sexuelle, verbale (valeurs issues du code legacy ; **à compléter avec les valeurs réelles du dump**, Q-01). Idempotent par `slug`. |
| `ParametresSeeder` | tous | Nom de l'organisation, durées de session (verrouillage 10/15 min, expiration 30/60 min), 2FA pairs (recommandée), seuil de confidentialité (5), photos autorisées (non), rétention **illimitée** (valeurs nulles, décision client 2026-12-07), tentatives max (5). |
| `TexteConsentementSeeder` | tous | Version initiale du texte (brouillon à valider juridiquement, Q-12). |
| Commande `besypo:admin-creer` | tous | Premier admin : mot de passe saisi de façon interactive, 2FA à l'activation ; aucun mot de passe en dur. |
| `DemoSeeder` | **`local` uniquement** (refuse tout autre `APP_ENV`) | 1 admin, 3 pairs, 30 victimes et 60 cas synthétiques par factories (noms fictifs fr_FR, domaines `.invalid`). Mot de passe de démonstration lu depuis `DEMO_PASSWORD` du `.env` local, jamais committé. |

Factories : `UserFactory`, `VictimeFactory`, `CasFactory`, `SuiviCasFactory`, `MessageFactory` (aussi utilisées par les tests).

## 10. Plan d'import des données legacy

### 10.1 Principes (décisions client)
1. Le **dump réel n'est pas dans le dépôt** : il est fourni à l'exécution (chemin en argument), jamais committé ; `.gitignore` et contrôle CI refusent `*.sql`, `*.sql.gz`.
2. Import **idempotent**.
3. **Rapport de parité** à chaque exécution.
4. **Anonymisation obligatoire** hors production.
5. **Retour arrière** par exécution.

### 10.2 Commande
```
php artisan besypo:import-legacy
    --dump=<chemin>           # dump .sql ou .sql.gz fourni à l'exécution
    --connexion=legacy        # alternative : schéma déjà chargé
    --photos=<dossier>        # copie des photos legacy (assets/img), optionnel
    --dry-run                 # simule, n'écrit rien
    --anonymize               # obligatoire si APP_ENV != production
    --update                  # met à jour les lignes dont l'empreinte a changé
    --admin-emails=a@x,b@y    # comptes legacy à promouvoir admin
    --lot=500
    --rapport=<fichier.json>
    --rollback=<run_ulid>
    --nettoyer                # supprime le schéma de transit à la fin
```
Étapes : (1) garde-fous (environnement, anonymisation, sauvegarde récente exigée en production, empreinte du dump enregistrée) ; (2) restauration du dump dans un schéma de transit `besypo_legacy_<run>` (connexion `legacy`, client `mysql`, jamais dans le schéma applicatif) ; (3) inventaire des colonnes réellement présentes (colonne absente = anomalie `colonne_absente`, pas d'arrêt) ; (4) import par table, par lots, transaction par lot ; (5) rapport de parité ; (6) nettoyage.
Ordre : référentiels, utilisateurs, victimes, consentements, cas, pivot services, suivis, conversations/messages, archives d'activité, paramètres, photos.

### 10.3 Mapping table par table

#### `admin` vers `users`
| Colonne legacy | Cible | Transformation / règle |
|---|---|---|
| id_admin | users.legacy_id | Clé d'idempotence |
| email | email | Minuscule, trim ; doublon = anomalie `email_doublon`, second compte non importé |
| username | — | Non repris (connexion par e-mail) ; e-mail vide = `username@import.invalid` + anomalie |
| firstname, lastname | prenom, nom | Trim, majuscule initiale ; vide = « À compléter » + anomalie |
| phonenumber | telephone | E.164 (+229 par défaut) ; invalide ou doublon = null + anomalie |
| password, token | — | **Non importés** : hashes et jetons dérivent d'identifiants exposés (SEC-C2, SEC-C5) ; chaque compte reçoit une invitation (`password` null) |
| status (0/1 « en ligne ») | statut | Non repris comme vérité ; statut déterminé par `type_admin` |
| type_admin | rôle + statut | `pair` : rôle `pair`, statut `en_attente` jusqu'à acceptation de l'invitation ; `guest` : statut `archive`, anomalie `role_guest` (Q-03) ; `''` ou autre (comptes issus de l'inscription publique, SEC-C3) : statut `archive`, aucun rôle, anomalie `compte_suspect` ; **aucun compte promu admin automatiquement** : uniquement par `--admin-emails` ou `besypo:admin-creer` |
| gender | genre | `Masculin`→`masculin`, `Feminin`→`feminin`, autre→`non_precise` |
| city, country, address | ville, pays, adresse | Trim ; adresse chiffrée |
| state, birth_date | — | Non repris (minimisation), comptés au rapport |
| photo | photo_chemin | Copie depuis `--photos` vers le disque privé, nom généré ; absent = null + anomalie ; `user.jpg` ignoré |

#### `users` (comptes victimes pour chat), fusionné dans `victimes`
| Colonne legacy | Cible | Règle |
|---|---|---|
| id_user | — | Sert à retrouver `profile.id_user` |
| email | victimes.email si `profile.email` vide | — |
| username, password, token | — | Non repris (pas de compte victime en v1, Q-02) |
| sms_code | — | **Jamais repris** (code en clair), compté au rapport |

#### `profile` vers `victimes`
| Colonne legacy | Cible | Règle |
|---|---|---|
| id_profil | legacy_id | Clé d'idempotence |
| firstname, lastname | prenom, nom [C], nom_hash | Trim ; vide = « Non renseigné » + anomalie |
| email | email [C], email_hash | Validation ; invalide = null + anomalie |
| phone_number | telephone [C], telephone_hash | E.164 ; invalide = null + anomalie |
| gender | genre | Comme `admin.gender` |
| marital_status | situation_matrimoniale | Dictionnaire de normalisation (casse/accents) ; inconnu = `non_precise` + anomalie `valeur_inconnue` |
| occupation | profession | Trim |
| dob | date_naissance [C], annee_naissance | Date invalide, future ou `0000-00-00` = null + anomalie |
| country, city, state, address | pays, ville, region, adresse [C] | Trim |
| photo | photo_chemin | Voir `admin.photo` |
| id_pair | pair_referent_id | Via `import_mappings` ; vide ou introuvable : compte système « Non affecté » (créé par l'import, statut `archive`, rôle `pair`) + anomalie `pair_orphelin` ; `a_verifier = 1` |
| available | — | Ignoré (table d'origine incertaine) |
| created_at, updated_at | idem | Conservés ; invalides = date d'import |
| (consentement) | consentements | Une ligne `source=import_legacy`, `accorde=1`, `moyen_recueil=autre` : **consentement non démontré**, victime signalée pour régularisation (RG-015) |
| (code) | code | `VIC-AAAA-NNNNN` selon l'année de `created_at`, par ordre de `id_profil` |

#### `violence_type` vers `types_violence`, `category` vers `categories_cas`
| Colonne legacy | Cible | Règle |
|---|---|---|
| id_violence_type / id_category | legacy_id | — |
| lib_violence_type / lib_category | libelle | Trim ; doublon (insensible casse) = fusion dans la première ligne, mapping des deux ids, anomalie `libelle_doublon` |
| description | description | — |
| status | actif | `1` actif, sinon désactivé (à confirmer) |
| slug | slug | Régénéré si absent ou dupliqué |

#### `cas` vers `cas` et `cas_types_service`
| Colonne legacy | Cible | Règle |
|---|---|---|
| id_cas | legacy_id | — |
| id_profile | victime_id | Via mapping ; absent = **cas non importé**, anomalie `victime_introuvable` (erreur) |
| id_violence_type, id_category | type_violence_id, categorie_id | Via mapping ; absent = valeur « Non précisé » (créée, désactivée) + anomalie |
| date_cas | date_faits | Invalide = date de `created_at` + anomalie |
| time_cas | heure_faits | Invalide = null |
| message_cas | recit [C] | **Décodage d'entités HTML en une passe** (le legacy appliquait `e()` avant insertion : double échappement, SEC-E6), suppression de balises, trim |
| number_cas (`CAS#`+nombre, non unique) | numero_legacy | Conservé ; **nouveau** `numero` `CAS-AAAA-NNNNN` par ordre de `created_at` puis `id_cas` ; table de correspondance dans le rapport |
| type_service | cas_types_service | `Information Utiles`→« Informations utiles », `Ecoute et Conseils`→« Écoute et conseils », `Consultations`→« Consultations » ; inconnu/vide = aucun service + anomalie ; RG-021 non imposée aux anciens cas |
| created_at | ouvert_le, created_at | — |
| (statut) | statut | Aucun statut en legacy : `en_cours` si au moins un suivi, sinon `ouvert` (à valider, Q-11). Les quatre statuts ajoutés en phase 5 bis (`en_attente`, `oriente`, `perdu_de_vue`, `abandonne`) ne sont jamais produits par l'import : ils sont saisis dans l'application |
| (responsable) | pair_responsable_id | = référent de la victime |
| (derniere_activite_le) | derniere_activite_le | Max(date des suivis, created_at) |

#### `suivicas` vers `suivis_cas`
| Colonne legacy | Cible | Règle |
|---|---|---|
| id_suivicas | legacy_id | — |
| id_cas | cas_id | Via mapping ; absent = anomalie `cas_introuvable`, ligne ignorée |
| qualification | qualification | Trim ≤ 255 (troncature + anomalie `tronque`) |
| action, suivi | action, suivi [C] | Décodage d'entités ; les deux vides = ignorée + anomalie |
| (created_at) | date_suivi | Colonne manquante : date de création du cas + anomalie `date_inconnue` |
| (auteur) | auteur_id | Inconnu : null (« Historique importé ») |

#### `logs` vers `archives_activite_legacy`
`id`→legacy_id ; `id_admin`→auteur_id (via mapping, sinon null) ; `activity`→texte [C] (balises supprimées, SEC-M4, jamais rendu en HTML) ; `created_at`→date_activite (null si absent). Hors production, le texte est remplacé par « Action historique » (il contient des noms).

#### `chat_message` vers `conversations` et `messages`
| Colonne legacy | Cible | Règle |
|---|---|---|
| chat_message_id | messages.legacy_id | — |
| from_user_id / to_user_id | participants | Ids de types mélangés (admin vs profil) : l'expéditeur est reconnu dans `admin`, le destinataire dans `profile`. Une conversation `archive_victime` par couple (personnel, victime) ; ni l'un ni l'autre reconnu = anomalie `chat_participants_inconnus`, message ignoré |
| chat_message | contenu [C] | Texte brut, entités décodées |
| status (1 = lu) | lu_le | = created_at si 1, sinon null |
| chat_time | created_at | — |
Conversations importées : `archive_victime`, lisibles des admins uniquement (Q-08), non réutilisées comme canal actif.

#### `system_setting` vers `parametres`
`company_name`, `website_name`, `website_url`→`organisation.nom`, `.site`, `.url` ; `contact`, `email`, `phone_number`→`organisation.contact`, `.email`, `.telephone` ; `address`, `city`, `state`, `country`, `postal_code`→`organisation.adresse`… ; `logo`→`organisation.logo` (copie du fichier). Les valeurs non vides remplacent celles des seeders.

### 10.4 Cas d'erreur
| Code | Situation | Traitement |
|---|---|---|
| `colonne_absente` | Colonne attendue absente | Valeur par défaut, avertissement |
| `email_doublon` | Même e-mail pour 2 comptes | Premier importé, second ignoré, erreur |
| `pair_orphelin` | `id_pair` sans pair | Rattachement « Non affecté », `a_verifier` |
| `victime_introuvable` | Cas sans victime | Cas non importé, erreur |
| `cas_introuvable` | Suivi sans cas | Ignoré |
| `libelle_doublon` | Référentiel dupliqué | Fusion + mapping |
| `valeur_inconnue` | Énumération hors dictionnaire | `non_precise`, avertissement |
| `date_invalide` | Date impossible | Null ou repli, avertissement |
| `compte_suspect` | `type_admin=''` | Archivé sans rôle (SEC-C3) |
| `role_guest` | Compte `guest` | Archivé |
| `fichier_manquant` | Photo absente | Null, info |
| `chat_participants_inconnus` | Message sans correspondant | Ignoré |
| `encodage` | Caractères mal encodés | Conversion `latin1`→`utf8mb4` si détecté, sinon remplacement |
| `tronque` | Valeur trop longue | Troncature, avertissement |
Une erreur de ligne n'interrompt pas l'import (transaction par lot, reprise possible). Les erreurs structurelles (dump illisible, schéma de transit non créé, garde-fous non satisfaits) interrompent avant toute écriture.

### 10.5 Anonymisation (hors production, `--anonymize` obligatoire)
- Faker `fr_FR` initialisé par une graine dérivée de `legacy_id` : mêmes entrées, mêmes sorties.
- Remplacés : prénoms, noms, e-mails (`*@exemple.invalid`), téléphones, adresses, dates de naissance (année préservée à ±1), photos (non copiées), récits, actions, suivis, messages (texte neutre de longueur comparable), texte du journal, noms et e-mails des pairs.
- **Conservés** (rapports comparables) : dates, genre, catégorie, type de violence, type de service, ville, associations et ordre.
- Refus d'exécution sans `--anonymize` quand `APP_ENV` ≠ `production` (test dédié).

### 10.6 Vérifications de parité
Le rapport (`import_runs.rapport` et fichier JSON) contient :
1. **Comptes** par table : `lus = importés + ignorés + en erreur` (égalité exigée).
2. **Sommes de contrôle** : somme des ids legacy importés, nombre de cas par victime, de suivis par cas.
3. **Rapports** : les six requêtes de rapport du legacy (`rapport`, `rapport_pair`, `rapport_type_violence`, `rapport_category`, `rapport_type_service`, `rapport_general`) exécutées sur le schéma de transit et les rapports Laravel sur la cible, comparaison cellule par cellule ([PLAN_DE_TESTS.md](PLAN_DE_TESTS.md) §8) ; écarts attendus (cas non importés, doublons fusionnés) justifiés par une anomalie.
4. **Anomalies** par code et gravité.
5. **Références** : aucune clé orpheline, `legacy_id` uniques.
6. **Fichiers** : photos copiées / attendues, hash.
Critère d'acceptation : 0 écart non expliqué, 0 anomalie `erreur` non traitée ou non signée par le client.

### 10.7 Idempotence
- `import_mappings (table_legacy, id_legacy)` unique ; relance : ligne inchangée (même `empreinte`) ignorée, ligne modifiée mise à jour seulement avec `--update`, ligne absente de la source non supprimée (signalée).
- Numéros de cas générés une seule fois, conservés via le mapping.
- Verrou : un seul import en cours (`import_runs`).

### 10.8 Rollback
- Chaque ligne créée est référencée dans `import_mappings` avec son `run_id`.
- `--rollback=<run>` supprime physiquement, en transaction et dans l'ordre inverse des dépendances, les lignes **créées** par ce run (les lignes modifiées par `--update` sont restaurées depuis l'état `avant` conservé dans le rapport) ainsi que les fichiers copiés, puis marque le run `annule`.
- Filet : sauvegarde complète avant tout import en production (exigée par la commande) ; restauration de cette sauvegarde = retour arrière total.
- Le schéma de transit contient des données réelles non chiffrées : supprimé après validation (`--nettoyer`).

### 10.9 Sécurité de l'import
Production : import réalisé une fois par l'exploitant depuis un poste sécurisé, dump supprimé ensuite ; la commande journalise l'empreinte du dump, jamais son contenu. Autres environnements : anonymisation obligatoire, aucune donnée réelle.

## 11. Traçabilité

| Élément | Exigences | RG | Audit |
|---|---|---|---|
| `users`, `invitations`, `demandes_acces` | EX-AUT-01..06, EX-PAI | RG-001..003, 012, 013 | SEC-C3, M7 ; ARC-S3, S4 |
| Référentiels | EX-REF | RG-010, 011 | ARC §2.1, §3.2 |
| `victimes`, `consentements`, `pieces_jointes` | EX-VIC | RG-014..016, 026 | SEC-C4, E4, E5, M5 |
| `cas`, `suivis_cas`, `sequences_numeros` | EX-CAS | RG-020..025 | ARC §3.3 |
| `conversations`, `messages` | EX-CHT | RG-030, 031 | SEC-M6 |
| `activity_log`, `archives_activite_legacy` | EX-JRN | RG-040 | SEC-M4 |
| `parametres` | EX-PAR | — | ARC §3.2 |
| `demandes_droits`, `exports` | EX-CNF, EX-RAP-07 | RG-034, 042 | SEC-M5 |
| Import | EX-IMP-01..08 | RG-043, 044 | ARC §2.3 ; SEC-C2 (hashes non repris) |
| Chiffrement | EX-VIC-04, EX-SEC-17 | RG-016 | SEC-E4 |
