# PLAN_IMPLEMENTATION : plan de A à Z

Projet **besypo-laravel**. Version 1.0, 7 décembre 2026. Découpe la réalisation en 12 phases (0 à 11). Exigences : [SRS.md](SRS.md), [NFRS.md](NFRS.md), [FRS.md](FRS.md) ; base : [BASE_DE_DONNEES.md](BASE_DE_DONNEES.md) ; tests : [PLAN_DE_TESTS.md](PLAN_DE_TESTS.md) ; conventions : [STANDARDS_DEVELOPPEMENT.md](STANDARDS_DEVELOPPEMENT.md).

## Sommaire
1. [Principes et hypothèses](#1-principes-et-hypothèses)
2. [Vue d'ensemble](#2-vue-densemble)
3. [Définition de « terminé » commune](#3-définition-de-terminé-commune-dod)
4. [Phases détaillées](#4-phases-détaillées)
5. [Dépendances](#5-dépendances)
6. [Risques du plan](#6-risques-du-plan)
7. [Jalons et recette](#7-jalons-et-recette)
8. [Traçabilité](#8-traçabilité)

## 1. Principes et hypothèses

- Stack du squelette : PHP 8.3, Laravel 13.45, Livewire 4.4 (versions à épingler ; toute API Livewire utilisée est vérifiée sur la documentation 4.x avant usage).
- Chaque phase livre un incrément **utilisable et testé** ; sécurité et journalisation sont intégrées dès la phase 0 (pas ajoutées à la fin).
- Ordre de conversion de l'audit respecté : authentification, référentiels, pairs, victimes, cas/suivi, chat, rapports/exports, PWA (audit d'architecture §5).
- **Git/GitHub : aucun push ni dépôt distant avant la fin**, quand l'implémentation est 100 % fonctionnelle et recettée (décision client). Les commits locaux éventuels suivent [STANDARDS_DEVELOPPEMENT.md](STANDARDS_DEVELOPPEMENT.md) ; la phase 11 contient l'étape finale « publication des dépôts ».
- Estimation d'effort **relative** en points de charge (1 point = environ 1 jour-développeur senior, ordre de grandeur) ; intervalle = incertitude ; à recaler après la phase 0.
- Le dump legacy n'est pas disponible : la phase 10 dépend de sa fourniture (Q-01) ; la phase 5 reste exécutable sans, avec des valeurs de référentiel par défaut.

## 2. Vue d'ensemble

| Phase | Intitulé | Effort (pts) | Sprint | Dépend de |
|---|---|---|---|---|
| 0 | Socle et sécurité | 10 à 14 | S1 | — |
| 1 | Authentification | 8 à 12 | S2 | 0 |
| 2 | Référentiels | 4 à 6 | S3 | 1 |
| 3 | Pairs | 8 à 11 | S3 à S4 | 1, 2 |
| 4 | Victimes | 12 à 16 | S4 à S5 | 3 |
| 5 | Cas et suivi | 14 à 20 | S5 à S7 | 2, 4 |
| 6 | Chat et notifications | 9 à 13 | S7 à S8 | 1, 5 |
| 7 | Rapports et exports | 10 à 14 | S8 à S9 | 5 |
| 8 | Tableau de bord KPIs | 5 à 8 | S9 | 5, 7 |
| 9 | PWA, SEO, performance | 7 à 10 | S10 | 0 à 8 |
| 10 | Import des données | 10 à 15 | S10 à S11 | 4, 5, 6, dump |
| 11 | Recette et durcissement | 12 à 18 | S11 à S12 | toutes |
| Total | | 109 à 157 | environ 12 sprints de 2 semaines pour 1 à 2 développeurs | |

Chemin critique : 0, 1, 3, 4, 5, 10, 11. Les phases 6, 7, 8 peuvent être parallélisées après la phase 5 si deux développeurs sont disponibles.

## 3. Définition de « terminé » commune (DoD)

Une tâche est terminée lorsque :
1. le code respecte les standards (Pint, Larastan niveau 8, ESLint) ;
2. les tests unitaires, fonctionnels et Livewire associés passent ; chaque Policy touchée a ses tests d'autorisation (propriétaire, autre pair, admin, anonyme) ;
3. aucune requête SQL concaténée, aucun `{!! !!}` sur du contenu utilisateur, validation par Form Request/Form Object ;
4. les écritures et consultations sensibles sont journalisées ;
5. les messages sont en français, accessibles (axe-core sans violation sur l'écran), responsive 390/768/1024/1440 ;
6. aucune erreur ni avertissement dans les journaux pendant le parcours testé ;
7. la documentation concernée (docs/, README) est à jour ;
8. aucun secret ni donnée réelle dans le diff ;
9. revue de code par un pair effectuée.

## 4. Phases détaillées

### Phase 0 : Socle et sécurité
**Objectif** : poser une base saine et sûre avant toute fonctionnalité.
**Livrables**
- Verrouillage des versions (`composer.lock`, `package-lock.json`), PHP 8.3, extensions requises, `.env.example` sans valeur réelle, `.gitignore` (dumps, logs, `.env`, `storage` privé, exports).
- Paquets (après ADR) : Fortify, spatie/laravel-permission, spatie/laravel-activitylog, Pest + plugins (Livewire, arch), Larastan, Pint, PhpSpreadsheet/openspout, DomPDF, SweetAlert2, Chart.js (dynamique), Faker fr_FR (dev).
- Structure en couches (`Domain`, `Actions`, `Services`, `Livewire`, `Policies`), tests d'architecture `arch()`.
- Configuration Tailwind avec les tokens de `refonte.css` (couleurs, rayons, ombre, Montserrat auto-hébergée), composants Blade de base (`x-button`, `x-input`, `x-badge`, `x-dialog`, `x-kpi`), layouts public et application (`LAYOUT.md`), composant de toasts SweetAlert2 (`TOAST.md`).
- Middleware : en-têtes de sécurité et CSP à nonce, `noindex` des zones privées, force HTTPS, throttle, journal d'accès.
- Pages d'erreur françaises (403, 404, 419, 429, 500, 503) ; configuration des journaux (JSON, masquage).
- Migrations socle (01 à 07 de [BASE_DE_DONNEES.md](BASE_DE_DONNEES.md) §8), enums du domaine.
- CI locale (script) : Pint, Larastan, Pest, `composer audit`, `npm audit`, scan de secrets, build Vite, budgets de performance.
**Critère de sortie** : application vide qui démarre, `arch()` et tests de socle verts, en-têtes de sécurité vérifiés, build Vite sous budget, aucune dépendance vulnérable haute/critique.
**Dépendances** : aucune. **Risques** : choix de versions Livewire 4/Laravel 13 récents (vérifier compatibilité des paquets spatie et Fortify avec Laravel 13) ; atténuation : ADR et spike d'une demi-journée par paquet. **Exigences** : EX-ARC-01..05, EX-SEC-01..07, EX-SEC-10..16, EX-SEO-01, EX-QUA-02..04.

### Phase 1 : Authentification
**Livrables** : écrans SCR-AUT-01 à SCR-AUT-08 ; Fortify configuré (connexion unique par e-mail, 2FA TOTP, confirmation de mot de passe, reset sécurisé, throttle) ; migrations 01, 09 ; commande `besypo:admin-creer` ; seeders de rôles/permissions ; invitation et engagement de confidentialité ; demande d'accès (honeypot, throttle) ; verrouillage, `last_seen_at`, expiration d'inactivité ; e-mails (invitation, reset, changement de mot de passe) ; redirections 301 des anciennes URL.
**Critère de sortie** : tests TS-03, TS-04, TS-06 (PLAN_DE_TESTS) verts ; un admin sans 2FA ne peut rien faire d'autre que l'activer ; aucune inscription publique ne donne accès ; message identique compte inconnu/mauvais mot de passe ; parcours clavier et lecteur d'écran validé.
**Dépendances** : phase 0, SMTP de test (ou transport `log` en local). **Risques** : SMTP indisponible (R-06) ; adoption 2FA (R-05). **Exigences** : EX-AUT-01..06 ; RG-001..003, 006..008 ; audit SEC-C2, C3, E3.

**Avancement phase 1 (2026-12-08) : réalisée, avec les écarts ci-dessous.**
- Fait : inscription du pair en 3 étapes (Livewire `Auth\Inscription`, `/inscription`), compte `en_attente`, e-mail de vérification à lien signé (60 min, sans connexion), écran d'attente (`/en-attente-approbation`), page admin « Demandes d'inscription » (`/admin/demandes-inscription`, approuver ou refuser avec motif, notifications base + e-mail, journal d'activité, compteur dans le menu et le tableau de bord admin), migration `demandes_acces`, `DemandeAccesPolicy`, Actions `DeposerDemandeInscription`, `VerifierEmailInscription`, `TraiterDemandeInscription`. Connexion, 2FA obligatoire des admins, déconnexion, verrouillage (10/15 min), « se souvenir de moi » (24 h / 30 j), mot de passe oublié : déjà livrés en phase 0 et couverts par de nouveaux tests. Ajout : « Se déconnecter de tous les appareils » (profil sécurité).
- Écarts : table `invitations`, invitation par un admin et commande de création de pairs reportées en phase 3 (création/invitation) ; redirections 301 des anciennes URL : sans objet (aucune URL legacy exposée, voir tests 404) ; abstraction d'audience : seule la configuration Matomo existe (`config/besypo.php` `analytics`), aucune intégration ici.
- Tests : voir `tests/Feature/Inscription/*` et `tests/Feature/Securite/ParcoursAuthentificationTest.php` ; parcours navigateur Chrome vérifié (inscription, e-mail en mailer `log`, approbation admin, connexion).

### Phase 2 : Référentiels
**Livrables** : SCR-REF-01/02 pour catégories, types de violence, types de service ; `ReferentielPolicy` ; migration 08 ; `ReferentielsSeeder` ; table Livewire générique réutilisable (`x-table`, tri/recherche/pagination serveur) qui servira à tous les modules.
**Critère de sortie** : unicité en base, suppression refusée si utilisé, désactivation, journal ; tests de table (pagination, tri, recherche, état vide) ; axe-core sans violation.
**Dépendances** : phase 1. **Risques** : valeurs réelles inconnues (Q-01) ; seeder provisoire. **Exigences** : EX-REF-01..04, RG-010, RG-011.

**Avancement phase 2 (2026-12-08) : schéma de données complet, référentiels, import legacy ; réalisée, avec les écarts ci-dessous.**
- Fait : migrations 09 à 19 (référentiels, invitations + `users.formation_mineurs_validee_le`, textes de consentement, victimes, consentements, cas + pivot services + suivis, pièces jointes, conversations/participants/messages, droits + exports, archives d'activité legacy, tables d'import) ; modèles et relations ; enums (situation matrimoniale, moyen de recueil, type de conversation, droits, import, tranche d'âge, etc.) ; règle `CalculTrancheAge` (seuils paramétrables) ; casts `encrypted` sur tous les champs sensibles + empreintes HMAC (`Empreintes`, clé `BESYPO_HASH_KEY`) ; numérotation transactionnelle CAS/VIC/DRT (`GenerateurNumero`) ; consentement versionné et en ajout seul, texte publié immuable ; suivis et messages en ajout seul ; orientation sexuelle et identité de genre chiffrées, facultatives, jamais conservées pour un mineur ; Policies de base (victime, cas, suivi, référentiels, conversation et archive admin, pièce jointe, droits, import) avec scopes `visiblePar` ; factories ; seeders (`ReferentielsSeeder`, `TexteConsentementSeeder` brouillons, `ParametresSeeder` étendu, permissions ajoutées, `DemoSeeder` : 30 victimes et 60 cas synthétiques en local) ; chat interne : type `archive_victime` lisible des admins seuls ; action « Réautoriser la demande » (page Demandes d'inscription).
- Import `besypo:import-legacy` : 10 tables legacy, idempotent (empreinte de ligne), `--dry-run`, `--update`, `--rollback`, `--anonymize` obligatoire hors production, `--sauvegarde-confirmee` obligatoire en production, rapport de parité JSON sans donnée personnelle, anomalies typées, hachages et jetons jamais repris, aucune promotion admin. Éprouvé sur un dump FICTIF généré à l'exécution (`tests/Fixtures/LegacyDumpFactory.php`, aucun `.sql` versionné) et sur MySQL local (dry-run, import anonymisé, rejeu, retour arrière).
- Écarts : (1) le dump est lu directement en PHP (`SourceDumpSql`) sans schéma de transit, donc aucune donnée réelle non chiffrée n'est écrite dans une base intermédiaire (la source `--connexion` reste possible) ; (2) l'option `--admin-emails` du doc n'existe pas : aucune promotion par l'import, seul `besypo:creer-super-admin` crée un admin ; (3) `--nettoyer` sans objet ; (4) le retour arrière supprime les lignes créées mais ne restaure pas celles modifiées par `--update` (filet = sauvegarde) ; (5) les six rapports legacy comparés cellule par cellule relèvent de la phase 7 ; le rapport de parité couvre comptes, sommes de contrôle, références orphelines et anomalies ; (6) contraintes CHECK créées sur MySQL uniquement (SQLite des tests ne sait pas les ajouter) : les règles sont aussi tenues par le code ; (7) pas d'écran admin des anomalies ni d'interface de lecture des archives de chat (phase 6 et 10).
- Tests : `tests/Feature/Donnees/*`, `tests/Feature/Import/ImportLegacyTest.php`, `tests/Unit/{CalculTrancheAge,Normaliseur,SourceDumpSql}Test.php`, réautorisation dans `tests/Feature/Inscription/DemandesAdminTest.php`.

### Phase 3 : Pairs
**Livrables** : SCR-PAI-01 à 05 ; `UserPolicy` ; création/invitation/approbation, suspension, archivage, réaffectation (Action transactionnelle), fiche à onglets ; migrations 10 (consentement) si nécessaire ; paramètres de base (EX-PAR-01, 02).
**Critère de sortie** : cycle de vie complet des statuts testé ; archivage bloqué avec dossiers actifs ; un pair ne peut accéder à aucune page admin (403) ; journalisation de chaque changement.
**Dépendances** : phases 1 et 2. **Risques** : définition exacte de la réaffectation en cours de cas (Q-10). **Exigences** : EX-PAI-01..05, EX-PAR-01..04, RG-012, RG-013.

**Avancement phase 3 (2026-12-08) : réalisée, avec les écarts ci-dessous.**
- Fait : SCR-PAI-01 liste (`/admin/pairs` : KPI et onglets Actifs / En attente / Suspendus / Archivés, recherche, filtres ville et 2FA, tri par colonne, pagination 25, actions de masse suspendre et réaffecter, cartes empilées sous 768 px) ; SCR-PAI-02 création et modification (`/admin/pairs/nouveau`, `/admin/pairs/{ulid}/modifier`, page plein écran, e-mail et téléphone uniques avec les messages du cahier) ; SCR-PAI-03 fiche à onglets Profil, Victimes (codes anonymes), Cas (filtre de statut), Activité (journal filtré) avec renvoi d'invitation, suspension, réactivation, archivage, restauration, réinitialisation de la 2FA (mot de passe redemandé), attestation de la formation « mineurs » ; SCR-PAI-05 réaffectation atomique (aperçu des éléments, cible active, contrôle mineurs) ; SCR-AUT-07 `/invitation/{jeton}` ; `UserPolicy`, `ParametrePolicy` ; Actions `CreerPair`, `ModifierPair`, `InviterPair`, `AccepterInvitation`, `ChangerStatutPair`, `ReaffecterDossiersPair`, `ReinitialiserDoubleFacteurPair`, `EnregistrerFormationMineurs` ; règle de domaine `CycleVieCompte` ; commande `besypo:creer-pair` ; paramètres EX-PAR-01 et 02 (`/admin/parametres`, onglets Organisation et Sécurité, appliqués sans redéploiement) ; composants `x-ui.page-header`, `x-ui.pagination`, `x-ui.statut-compte`, `x-ui.en-tete-tri`, trait `AvecTableauServeur` (base de la table générique).
- Écarts : (1) SCR-PAI-04 : l'approbation et le refus restent sur l'écran existant « Demandes d'inscription » (phase 1) ; l'onglet En attente de la liste et la fiche y renvoient, aucun doublon d'écran ; (2) la photo de profil (EX-PAI-05, Could) est reportée à la phase 4 (service de fichiers privés) ; (3) les confirmations utilisent le `<dialog>` du socle et non SweetAlert2 (ADR-031) ; (4) la table générique `x-table` annoncée en phase 2 n'existait pas : un trait de liste serveur et des composants de tri/pagination sont livrés ici, sans `x-table` unique ; les écrans SCR-REF (référentiels) restent à faire ; (5) paramètres : seuls les onglets Organisation et Sécurité (EX-PAR-01, 02, 04) ; Conformité, E-mail (EX-PAR-03) et Maintenance restent à faire ; (6) la gestion des comptes administrateurs et des rôles reste hors périmètre (super admin, commande existante) ; (7) pas de notification e-mail à la suspension, à la réactivation ou à l'archivage.
- Mise à jour phase 4 : les écarts (2) photo de profil, (3) confirmations en SweetAlert2, (4) écrans SCR-REF, (5) onglets Conformité, E-mail et Maintenance et (7) e-mails de statut sont levés ; voir l'avancement de la phase 4.
- Hypothèses à valider par BESYP : Q-10 (transfert sans validation tierce, D-21), blocage de l'archivage par les victimes en plus des cas (D-22), formation « mineurs » attestée par un administrateur sans module de formation (D-23).
- Tests : `tests/Feature/Pairs/{GestionPairs,CycleDeVie,Invitation,SecuritePairs,Parametres}Test.php` (rôles, élévation de privilège, 404 hors cible, propriétés verrouillées, atomicité, mineurs, jeton haché et à usage unique, limitation d'essais, application des paramètres) ; parcours navigateur Chrome sur la liste, la fiche, l'invitation de bout en bout et les paramètres aux 4 largeurs.
### Phase 4 : Victimes
**Livrables** : migrations 10, 11, 12, 16 ; modèle `Victime` (casts `encrypted`, empreintes, trait `ChampsChiffres`) ; `VictimePolicy` et scope `visiblePar` ; SCR-VIC-01 à 03 ; consentement versionné ; détection de doublon ; pièces jointes privées (service `FichiersPrives`, téléchargement autorisé, ré-encodage des images) ; journal d'accès ; suppression logique avec motif ; seeders `TexteConsentementSeeder`.
**Critère de sortie** : tests d'accès croisés (TS-02), de chiffrement (valeur illisible en base), d'upload (TS-07), de consentement (TS-08) verts ; aucun N+1 (tests de nombre de requêtes) ; URL d'une victime d'un autre pair = 404.
**Dépendances** : phase 3. **Risques** : sur-collecte (R-10), photos (R-11), perte de clé (R-08) ; atténuation : champs facultatifs, procédure de clé dès cette phase. **Exigences** : EX-VIC-01..08, RG-004, 014..016, 025, 026.

**Avancement phase 4 (2026-12-09) : réalisée, avec les écarts ci-dessous.**
- Fait : SCR-VIC-01 liste (`/pair/victimes`, `/admin/victimes` : KPI, recherche par code, ville ou nom exact par empreinte, filtres pair et consentement, tri sur colonnes non chiffrées, 25 par page, corbeille admin, initiales pour un mineur) ; SCR-VIC-02 enregistrement en 5 étapes (identité, contact, consentement, pièces, récapitulatif) et modification en 2 étapes, avec avertissement moins de 15 ans, représentant légal obligatoire pour un mineur, téléphone E.164 (+229 par défaut), doublon non bloquant (téléphone et e-mail, message neutre hors périmètre) ; SCR-VIC-03 fiche à 5 onglets (Résumé, Cas, Consentements, Pièces jointes, Historique) avec journal d'accès à l'ouverture ; consentement versionné en ajout seul (recueil, retrait avec notification aux admins) ; pièces jointes privées (`FichiersPrives` : type par contenu, 5 Mo, noms piégés refusés, images ré-encodées, PDF actifs refusés, téléchargement par `PieceJointeController` seulement, 404 hors périmètre) ; suppression logique N3 avec cascade sur les cas et restauration symétrique ; changement de référent (admin) ; Actions `EnregistrerVictime`, `ModifierVictime`, `SupprimerVictime`, `ChangerReferentVictime`, `GererConsentement`, `GererPiecesJointes`, `DetecterDoublonVictime` ; `VictimePolicy` complétée (`reaffecter`, `gererConsentement`, `gererPieces`).
- Reliquats des phases 2 et 3 traités ici : (1) confirmations en SweetAlert2 sur tous les écrans (ADR-032, `confirm.js`, `<x-ui.confirm-btn>`) : pairs (liste et fiche), demandes d'inscription, victimes, référentiels, maintenance, 2FA, autres appareils ; (2) SCR-REF-01/02 : `/admin/referentiels` (3 listes, recherche, filtre de statut, création et modification en `<dialog>`, activation, suppression refusée si utilisé, Monter/Descendre, journal) ; (3) onglets Paramètres Conformité (rétention, mentions légales, contact droits, publication d'une nouvelle version de texte de consentement), E-mail (expéditeur, nom d'affichage, test d'envoi, aucun identifiant SMTP affiché) et Maintenance (état, activation avec mot de passe) ; (4) e-mails de suspension, réactivation, archivage et restauration d'un pair (sans motif) ; (5) photo de profil privée (EX-PAI-05) ; (6) axe-core installé (dev) et contrôle automatisé dans `scripts/e2e/parcours_phase4.py` (axe WCAG 2.x A/AA aux largeurs 1440 et 390, débordement horizontal à 1440, 1024, 768 et 390) ; (7) Larastan au niveau 8 sur tout `app`, `routes` et `database` (ADR-035).
- Écarts : (1) export de la liste des victimes (EX-VIC-07, « soumis à permission ») renvoyé à la phase 7 (rapports et exports) ; (2) bouton « Déclarer un cas » de l'onglet Cas : affiché dès que la route `*.cas.creer` existe (phase 5) ; (3) contexte de protection, signalement et mesures de protection d'un mineur (PROPOSITION_MINEURS §3 et §5) : seul le représentant légal est collecté, le reste attend la décision du juriste et la phase 5 ; (4) pièces jointes : pas de téléversement par glisser-déposer ni de barre de progression, pas d'antivirus (non disponible en mutualisé) ; (5) l'option « maintenance » écrit le fichier `storage/framework/down` : en hébergement mutualisé, vérifier les droits d'écriture avant la mise en service ; (6) la table générique `x-table` n'existe toujours pas (liste serveur par trait, voir phase 3) ; (7) le texte de consentement reste un brouillon (Q-12) ; le libellé de version est limité à 20 caractères.
- Bugs trouvés grâce à MySQL (invisibles sous SQLite) et corrigés : `TexteConsentementSeeder` (assignation de masse refusée hors production et version de 24 caractères pour une colonne de 20).
- Tests : `tests/Feature/Victimes/*` (enregistrement, accès croisé TS-02, chiffrement et liste sans N+1, fichiers TS-07, consentement TS-08, cycle de vie), `tests/Feature/Referentiels/*`, `tests/Feature/Pairs/{NotificationsStatut,PhotoProfil}Test.php`, `tests/Feature/ConfirmationSweetAlertTest.php`.


### Phase 5 : Cas et suivi
**Livrables** : migrations 07, 13, 14, 15 ; Actions `DeclarerCas`, `AjouterSuivi`, `ChangerStatutCas`, `RouvrirCas`, `SupprimerCas` ; générateur de numéro transactionnel ; machine d'états dans `Domain` ; `CasPolicy` ; SCR-CAS-01 à 04 (liste, assistant de déclaration, fiche à onglets, suivi) ; pièces jointes de cas ; corbeille admin.
**Critère de sortie** : TS-02 étendu aux cas ; 100 créations concurrentes = 100 numéros uniques ; transitions interdites refusées ; suivis non modifiables par un pair ; création victime + cas atomique ; déclaration d'un cas < 3 min en mobile (chronométré sur prototype).
**Dépendances** : phases 2 et 4. **Risques** : statuts attendus par l'observatoire (Q-11) ; complexité de l'assistant ; atténuation : machine d'états isolée et testée. **Exigences** : EX-CAS-01..08, RG-020..025.

**Avancement phase 5 (2026-12-09) : réalisée, avec les écarts ci-dessous.**
- Fait : SCR-CAS-01 liste (`/pair/cas`, `/admin/cas` : KPI cliquables, onglets Tous / Ouverts / En cours / Transmis / Clos / Corbeille admin, recherche par numéro ou code de personne, filtres catégorie, violence, service, pair, période des faits, « sans suivi depuis N jours », tri sur colonnes non chiffrées, 25 par page, sans N+1 testé) ; SCR-CAS-02 assistant de déclaration en 5 étapes (personne existante ou nouvelle personne avec consentement, faits, services, récit, récapitulatif ; `?victime=` depuis la fiche victime ; brouillon local des listes choisies seulement) et modification du cas en 3 étapes ; SCR-CAS-03 fiche à 5 onglets (Résumé avec récit à la demande journalisé, Suivi en chronologie, Victime, Pièces jointes, Historique) ; SCR-CAS-04 dialogue de suivi (date, qualification avec suggestions, action, observations, nouveau statut facultatif) et suivi rectificatif ; Actions `DeclarerCas` (victime + cas atomiques, RG-024), `ModifierCas`, `ChangerStatutCas`, `RouvrirCas`, `SupprimerCas`, `AjouterSuivi`, `MasquerSuivi`, `GererPiecesCas`, `EnregistrerSignalement` ; machine d'états `Domain/Rules/TransitionsStatutCas` ; `CasPolicy` complétée (statut, clore, rouvrir, suivis, masquage, pièces, signalement, corbeille) ; corbeille administrateur avec restauration ; bouton « Déclarer un cas » actif sur la fiche victime, cas liés cliquables ; entrée de menu « Mes cas » / « Cas » ; confirmations SweetAlert2 (`<x-ui.confirm-btn>`) pour statut, clôture, réouverture, suppression, masquage, retrait de pièce.
- Reliquats de la phase 4 : traités sans avis juridique (indicateur de danger imminent, mesures de protection, contexte de protection du mineur, trace de signalement, clôture refusée tant que l'âge est non précisé) ; **non traités, en attente du juriste** : obligation, délai et rappel de signalement, administrateur référent protection de l'enfance, procédure d'exception de consentement, fiche réflexe et numéros d'urgence, renouvellement annuel de la formation (voir D-38).
- Écarts : (1) l'onglet Messages de la fiche cas relève de la phase 6 ; (2) pas de notification aux administrateurs à la déclaration d'un cas ni de rappel de cas sans suivi (phase 6) ; (3) pas d'export de la liste des cas (phase 7) ; (4) la priorité (Could) est saisissable mais n'a pas de filtre ; (5) le chronométrage « moins de 3 minutes en mobile » est mesuré par le parcours navigateur à 390 px sur un jeu synthétique (voir le résultat dans le rapport de phase), pas sur un prototype avec de vrais pairs ; (6) *levé en phase 5 bis* : l'attribution d'un cas existe (D-45) ; (7) statuts attendus par l'observatoire (Q-11) toujours à valider.
- Tests : `tests/Feature/Cas/{DeclarationCas,AccesCroiseCas,StatutsEtSuivis,ListeEtPiecesCas}Test.php` (TS-02 étendu aux cas : 404 hors périmètre, IDOR, propriétés verrouillées, mineurs, corbeille ; 100 numéros distincts ; transitions ; suivi en ajout seul ; masquage ; atomicité ; journal sans identité ; pièces), `tests/Unit/TransitionsStatutCasTest.php` ; navigateur : `scripts/e2e/parcours_phase5.py` (axe-core A/AA et débordement aux 4 largeurs) et `scripts/e2e/concurrence_cas.php` (10 processus x 10 cas sur MySQL local = 100 numéros distincts).

**Phase 5 bis (2026-12-10) : validations de l'utilisateur sur les cas, réalisée.**
- Fait : (1) attribution d'un cas à un autre pair actif par un administrateur, sur la fiche et en lot depuis la liste, avec motif, historique en ajout seul, notification au pair, contrôle de la formation « mineurs » et visibilité limitée au cas (D-45, ADR-040) ; (2) cas ou suivi sans consentement actif autorisé avec justification (motif paramétrable dans Référentiels + commentaire), visible des administrateurs, notifié sans identité, indicateurs sur la fiche, les suivis et la liste, filtre « Consentement » (D-46, ADR-041) ; (3) un administrateur termine un cas d'âge non précisé avec motif, un pair non (D-47) ; (4) retrait de pièce par admin ou auteur, inchangé (D-37 confirmé) ; (5) huit statuts (ajout de `en_attente`, `oriente`, `perdu_de_vue`, `abandonne`), finalité paramétrable dans `StatutCas::finalite()`, machine d'états, badges Ganho (pastille + icône + texte), onglets et indicateurs, contraintes CHECK MySQL, import legacy inchangé (D-44, ADR-039).
- Écarts et points à valider : (a) liste de statuts à confirmer par l'observatoire (Q-11) ; (b) la procédure d'exception de consentement pour les mineurs du juriste reste ouverte : la dérogation s'applique aussi aux mineurs avec la même justification ; (c) pas de dérogation pour une NOUVELLE personne (son consentement est requis à l'enregistrement) ; (d) le pair attribué ne voit pas l'identité de la personne (code, genre, tranche d'âge) : à valider si le travail l'exige ; (e) le motif d'un statut intermédiaire est facultatif ; (f) un cas final ne peut pas être attribué (rouvrir d'abord) ; (g) le « preload » CSS/police signalé par la console : voir le rapport de phase.
- Tests : `tests/Feature/Cas/Phase5bisTest.php` (transitions, statuts finaux en lecture seule, âge non précisé, attribution, IDOR, mineurs, élévation, lot atomique, dérogation, journal sans identité, ajout seul, pièces), `tests/Unit/TransitionsStatutCasTest.php` (matrice des huit statuts) ; navigateur : `scripts/e2e/parcours_phase5.py` étendu (axe A/AA, 4 largeurs).



**Avancement phase 6 (2026-12-11) : réalisée, avec les écarts ci-dessous.**
- Fait : SCR-CHT-01 `/messages` (liste des conversations auxquelles on participe, KPI, recherche par interlocuteur, sujet ou numéro de cas, non lus, 25 par page, nouvelle conversation en `<dialog>`) ; SCR-CHT-02 fil (`Messagerie\Fil`, réutilisé par la page et par l'onglet « Messages » de la fiche cas) : bulles, accusé « Lu », texte brut, saisie Entrée / Maj+Entrée, erreur avec conservation du texte et « Réessayer », masquage par un administrateur avec motif (SweetAlert2), états vides ; chat interne au PERSONNEL, jamais avec la victime (D-48) ; une conversation par cas, accès dérivé du cas (ADR-042) ; lecture des archives importées par les administrateurs (`/admin/messages/archives`, lecture seule, ouverture journalisée) ; messages chiffrés, non modifiables ni supprimables ; contrôle des coordonnées et limites de débit (D-50) ; sondage adaptatif suspendu en onglet masqué (D-54) ; SCR-NTF-01 cloche (5 dernières, compteur accessible, sondage 30 s) et centre `/notifications` (KPI, filtres état / type / texte, lu / non lu, tout marquer lu, supprimer, ouverture protégée) ; préférences `/notifications/preferences` (catalogue de 12 événements, sécurité non désactivable) ; événements : cas déclaré, attribué, terminé / rouvert, suivi d'un administrateur, nouveau message, rappel de cas sans suivi, résumé quotidien, connexion depuis un nouvel appareil ; commandes planifiées `besypo:rappeler-cas-sans-suivi`, `besypo:resume-quotidien`, `besypo:purger-notifications` (cron `schedule:run` unique, D-53) ; pastille « Messagerie » et lien « Notifications » dans le menu ; compteurs en 2 requêtes agrégées ; e-mails sans numéro de cas ni code (D-49) ; migration `2026_12_11_000001`.
- Reliquats des phases précédentes levés : onglet Messages de la fiche cas ; notification aux administrateurs à la déclaration d'un cas ; rappel de cas sans suivi ; interface de lecture des archives de chat (phase 5 écarts 1 et 2, phase 3 écart 7 partiel, import écart 7).
- Écarts et points à valider : (a) pièces jointes de messages (EX-CHT-05, Could) non faites ; (b) conversations internes à DEUX personnes seulement (pas de groupe) ; (c) la suppression d’une notification est définitive et passe par une confirmation SweetAlert2 (règle du projet) : pas de « Annuler » après coup, la table Laravel n’a pas de suppression logique ; (d) `wire:poll` remplacé par un sondage Alpine pour garantir l'arrêt en onglet masqué ; (e) rappel de consentement et renouvellement annuel de la formation « mineurs » non faits (en attente du juriste, D-38) ; (f) seuil de rappel (30 jours) et intervalle (7 jours) par variables d'environnement, sans écran de paramètres ; (g) l'alerte « nouvel appareil » se fonde sur le journal de sécurité (navigateur / système et réseau /24) ; (h) le contrôle des coordonnées (e-mail, 8 chiffres) est volontairement simple et peut refuser à tort une longue suite de chiffres ; (i) Q-08 tranchée : chat interne uniquement. (j) un message d'un pair dans la conversation d'un cas ne prévient que les administrateurs DÉJÀ intervenus dans cette conversation (les autres la découvrent depuis la fiche du cas) : à valider, car notifier tous les administrateurs à chaque message serait très bruyant.
- Tests : `tests/Feature/Messagerie/MessagerieTest.php` (création et règles de destinataire, 404 hors périmètre dont le super administrateur, IDOR, ulid verrouillé, chiffrement, texte brut, ajout seul, coordonnées, limites de débit, archives, accusés, compteurs sans N+1, notifications sans contenu, masquage, mineurs, structure de page), `tests/Feature/Notifications/NotificationsTest.php` (événements, préférences, IDOR du centre, redirections internes seulement, compteurs, alerte nouvel appareil), `tests/Feature/Notifications/RappelsEtCasTest.php` (commandes planifiées, onglet Messages de la fiche cas) ; navigateur : `scripts/e2e/parcours_phase6.py` (axe A/AA et 4 largeurs, sondage suspendu en onglet masqué).


**Avancement phase 7 (2026-12-12) : réalisée, avec les écarts ci-dessous.**
- Fait : SCR-RAP-01 `/admin/rapports` et `/pair/rapports` (`Rapports\Index`) : les six rapports du legacy en onglets (Général, Mois et sexe, Par pair, Types de violence, Catégories, Types de service), filtres année (par défaut l'année en cours, « toutes » possible), mois, plage de dates, pair (admin), catégorie / violence, note de période et de date de calcul, tableau avec légende et totaux (toujours affiché : alternative tabulaire du graphique), graphique Chart.js (paquet npm local, chunk chargé seulement quand le graphique entre dans la fenêtre, aucune ressource tierce) ; services de requêtes `Services/Rapports/ServiceRapports` (agrégats SQL, aucune donnée chiffrée lue, périmètre `Cas::visiblePar` / `Victime::visiblePar`, cas supprimés exclus) ; seuil de confidentialité (D-57) ; SCR-RAP-02 export XLSX / CSV / PDF côté serveur (OpenSpout en flux, dompdf pour les tableaux courts), après confirmation SweetAlert2 du format et du MOT DE PASSE (revérifié côté serveur, 5 échecs / 15 min, 6 exports / minute), fichier sur le disque privé nommé par ULID, URL signée de 5 minutes à usage unique réservée à l'auteur (404 sinon), expiration 24 h et purge horaire (`besypo:purger-exports`), journal « export.cree » / « export.telecharge » (rapport, format, filtres, nombre de lignes : jamais le contenu) ; neutralisation des formules dans les cellules ; exports de listes (cas, personnes accompagnées, pairs) avec permission du module + `exports.exporter`, sans récit ni nom ni coordonnée (orientation et identité de genre : super administrateur + case explicite, vides pour un mineur) ; entrée de menu « Rapports » ; migration `2026_12_12_000001` (index de la table `exports` créée en phase 2).
- Reliquats levés : export de la liste des victimes (phase 4), export de la liste des cas (phase 5), comparaison cellule par cellule des six rapports legacy (import, écart 5).
- Écarts et points à valider : (a) le pair reçoit `rapports.voir` (lecture de SES cas, effectifs < seuil masqués) alors que la matrice historique le renvoyait au tableau de bord : choix du plan (« pair limité à son périmètre ») et de FRS §9, D-56 ; (b) le zéro n'est pas masqué, seuls les effectifs de 1 à seuil - 1 le sont, avec masquage complémentaire (D-57) ; le seuil renforcé pour les mineurs (`export.seuil_confidentialite_mineurs`) n'est pas appliqué car aucun rapport ne sépare les mineurs ; (c) définitions retenues là où le legacy est ambigu (D-58) : période = date des faits pour les cas, date d'enregistrement pour les victimes, date du suivi pour les suivis ; (d) pas d'export PDF des listes (plus de 500 lignes) ; (e) pas de rapport programmé ni envoyé par e-mail ; (f) les rapports sont calculés à chaque affichage (pas de cache : 8 requêtes agrégées au plus, à mesurer sur le volume réel en phase 8) ; (g) la parité est prouvée sur un jeu SYNTHÉTIQUE : la comparaison sur le dump réel anonymisé reste à faire à sa réception (Q-01) ; (h) le graphique est un histogramme unique (pas de choix du type) ; (i) la détection de doublon de nom du pair dans le rapport par pair suppose des noms distincts (deux pairs homonymes restent deux lignes).
- Tests : `tests/Feature/Rapports/RapportsEtExportsTest.php` (périmètre du pair, seuil et masquage complémentaire, mauvais mot de passe, CSV / XLSX / PDF, URL signée à usage unique, non signée, autrui, expirée, purge, limite 6/min, injection de formule, listes sans récit ni nom, 50 000 lignes en flux sous 40 Mo, PDF trop long, requêtes bornées), `tests/Parity/PariteRapportsLegacyTest.php` (oracle en PHP pur du jeu legacy comparé cellule par cellule aux six rapports) ; navigateur : `scripts/e2e/parcours_phase7.py` (axe A/AA et 4 largeurs, graphique différé, export avec mot de passe, téléchargement réel, pair masqué, suppression d'une notification avec confirmation SweetAlert2).
- Résultats (2026-12-12) : avant la phase, état de la phase 6 relancé : Pest 500 réussis / 1 ignoré (501), Pint et Larastan niveau 8 sans erreur (aucun correctif nécessaire). Fin de phase : Pest 519 réussis / 1 ignoré (520 tests, 4 442 assertions), Pint et Larastan niveau 8 sans erreur ; parcours Chrome (Playwright, `channel=chrome`) : 0 problème sur trois exécutions consécutives (une exécution intermédiaire en avait signalé un, non reproduit, cause non identifiée) ; suppression d'une notification (Annuler garde la notification, focus initial sur Annuler, Supprimer la retire avec le toast de succès) vérifiée en Chrome réel.

**Avancement phase 8 (2026-12-13) : réalisée, avec les écarts ci-dessous.**
- Fait : SCR-DSH-01 (administrateur) et SCR-DSH-02 (pair) dans un seul composant `Partage\TableauDeBord` (`/tableau-de-bord`, `/admin/tableau-de-bord`) : bonjour et rôle, actions rapides en boutons pilule, indicateurs cliquables (personnes accompagnées, cas ouverts / en cours / clos « dont N ce mois-ci », cas à relancer, pairs actifs, demandes d'inscription, messages non lus ; pour le pair : ses indicateurs, suivis du mois), zone « À surveiller » (cas sans activité depuis N jours avec la liste des plus anciens, demandes d'exercice de droit échues ou à moins de 7 jours, administrateurs actifs sans 2FA, nombre pour l'administrateur et noms pour le super administrateur, ou « Rien à signaler »), répartition par statut (huit statuts, zéros compris, barres par paliers car la CSP interdit le style en ligne), graphique « Cas par mois » (Chart.js différé, réutilise `graphiqueRapport`) avec tableau équivalent repliable et état vide, derniers cas, derniers suivis (pair), bouton « Actualiser » et heure du calcul ; `ServiceTableauDeBord` + `Indicateurs` (agrégats seulement, aucune donnée chiffrée) ; définition unique « cas à relancer » (`Cas::scopeSansActiviteDepuis`) partagée par la liste, le tableau de bord et la commande de rappel ; migration `2026_12_13_000001` (index couvrants choisis par mesure) ; recherche globale EX-DSH-05 (`RechercheGlobale`, touche « / », fenêtre `<dialog>`, périmètre et permissions, 5 résultats par famille, 60 / minute, aucun terme journalisé) ; barre du haut resserrée à 390 et 360 px ; le masquage rapide ferme toute fenêtre ouverte ; lien « Administration » du menu retiré (doublon).
- Décision « cache ou table de synthèse » prise sur des mesures (D-62) : ni l'un ni l'autre. Jeu de 60 000 cas, 30 000 personnes, 150 000 suivis : administrateur 1 044 ms -> 577 ms (requêtes agrégées, index couvrants) ; pair chargé 1 187 ms -> 204 ms ; volume réaliste (3 000 cas) : 59 ms / 51 ms. Un cache aurait contredit « compteurs identiques aux listes ». À réévaluer si l'écran administrateur dépasse 1 s sur le volume réel.
- Validations de l'utilisateur appliquées : masquage des petits effectifs conservé tel quel (D-57, avec masquage du voisin) ; le pair garde `/pair/rapports` (ses cas, sans export), matrice ROLES_ET_PERMISSIONS confirmée et testée (D-66).
- Écarts et points à valider : (a) l'alerte « demandes de droit » compte les demandes `recue` / `en_cours` mais n'a pas de lien : le module de traitement des droits est en phase 11 ; (b) pas de raccourci « Journal » (le journal n'a pas d'écran avant la phase 11) ; (c) FRS : « 6 KPIs » devenus 8 pour l'administrateur et 6 pour le pair (cas à relancer et messages non lus ajoutés) ; (d) les cas « clos ce mois-ci » se comptent à la date d'entrée en statut final (`clos_le`), qui vaut aussi pour « perdu de vue » et « abandonné » : l'indicateur principal ne compte que le statut `clos` ; (e) le graphique est un histogramme unique à la date des faits ; (f) la recherche ne trouve un nom de personne que s'il est saisi EXACTEMENT (les noms sont chiffrés), un pair n'y voit jamais la famille « Pairs » ; (g) le seuil de relance suit `RAPPEL_CAS_JOURS` s'il vaut 7, 15, 30 ou 60, sinon 30 ; (h) LCP mesuré en local sur le serveur de développement (voir résultats), pas de Lighthouse CI avant la phase 9.
- Tests : `tests/Feature/TableauDeBord/TableauDeBordTest.php` (compteurs = totaux des listes pour les deux rôles, mineurs, corbeille, fraîcheur, nombre de requêtes constant et borné, clos du mois, huit statuts, graphique sur 12 mois et alternative tabulaire, alertes et visibilité des noms, derniers suivis sans masqués ni autrui, accès, pair et rapports) et `RechercheGlobaleTest.php` (périmètre, nom exact, pairs réservés, mineurs, jokers, bornes, limite de débit, aucun journal) ; navigateur : `scripts/e2e/parcours_phase8.py` (compteur affiché = total de la liste ouverte au clic, graphique dessiné, tableau de 12 lignes, alertes, touche « / », focus, Échap, étanchéité du pair, masquage rapide, axe A/AA et 4 largeurs plus 360 px) ; mesures : `scripts/e2e/mesures_tableau_bord.php`, `mesure_lcp_tableau.py`.
- Résultats (2026-12-13) : Pest 546 réussis / 1 ignoré (547 tests, 4 607 assertions : 520 avant la phase + 27 nouveaux), Pint et Larastan niveau 8 sans erreur, relancés après le dernier correctif ; un premier passage complet avait échoué sur le seul test d'architecture « les services ne dépendent pas de Livewire » (constante empruntée à la liste des cas, déplacée dans le modèle `Cas`) ; la CSP a fait échouer la première version des barres (style en ligne), remplacées par des classes à paliers. Parcours Chrome réel (`channel=chrome`, Playwright, axe-core A/AA, 4 largeurs plus 360 px) : 0 problème sur deux passages complets ; trois autres tentatives se sont arrêtées avant le parcours à cause de l'état de la base de test (références de droits laissées par une exécution précédente, désormais nettoyées par `cleanup_local.php`) ou de la limite de connexions, sans lien avec le code. Trois défauts réels trouvés et corrigés par le navigateur : débordement horizontal de la barre du haut à 390 px (bouton « Rechercher » ajouté), style en ligne bloqué par la CSP, Échap qui ne fermait pas la recherche dans un champ `type=search` (champ passé en `type=text`). Mesures (MySQL local, jeu synthétique, médiane de 6) : service du tableau de bord, 63 000 cas / 31 500 personnes / 157 500 suivis : administrateur 14 requêtes, 627 ms ; pair très chargé (3 000 cas) 10 requêtes, 269 ms ; pair avec 19 000 cas (cas extrême irréaliste) 1 015 ms ; 3 000 cas : 80 ms et 41 ms. LCP / CLS en mobile 390 px, serveur de développement AVEC OPcache : 3 000 cas, administrateur LCP 0,62 à 1,18 s, pair 0,62 à 0,78 s ; 63 000 cas, administrateur LCP 1,11 à 1,30 s (TTFB 0,95 à 1,10 s), pair 0,68 à 0,86 s, CLS 0 ; SANS OPcache (`artisan serve`) sur 60 000 cas : administrateur LCP 2,3 à 3,3 s (TTFB 2,1 à 2,3 s), pair 1,8 à 2,9 s, donc le critère « LCP < 2 s » dépend d'OPcache actif (à vérifier sur l'hébergement, cPanel > PHP) et reste à confirmer par Lighthouse CI en phase 9.

### Refonte : design system Ganho (2026-12-09) — FAIT
Jetons et composants Ganho dans `resources/css/app.css`, polices auto-hébergées, logo, favicons et manifeste (`public/images/ganho`, `public/manifest.webmanifest`), gabarits (public, authentification en deux volets, application à barre latérale Nuit), toasts et confirmations SweetAlert2, e-mails, pages d'erreur. Logique métier, routes et policies inchangées. Voir ADR-038.

### Phase 6 : Chat et notifications
**Livrables** : migration 17 ; conversations liées à un cas ou internes ; messages chiffrés, accusés de lecture, `wire:poll` adaptatif ; notifications in-app et e-mails minimaux (`NOTIFICATIONS_SYSTEM.md`) ; compteur de non-lus sans N+1 ; préférences ; rappels de cas sans suivi (commande planifiée).
**Critère de sortie** : non-participant = 404 ; aucune donnée de victime dans les e-mails (test) ; messages non supprimables ; 2 requêtes maximum pour les compteurs de la barre latérale.
**Dépendances** : phases 1 et 5 ; décision Q-08 (canal avec la victime ou interne). **Risques** : périmètre incertain du chat (R-12) ; atténuation : v1 = messagerie interne, extension ultérieure. **Exigences** : EX-CHT-01..05, EX-NTF-01..04, RG-030..032.

### Phase 7 : Rapports et exports
**Livrables** : migration 19 ; services de requêtes pour les 6 rapports (SCR-RAP-01) avec année et filtres ; graphiques Chart.js différés avec alternative tabulaire ; exports XLSX/CSV/PDF côté serveur, journalisés, URL signées, confirmation de mot de passe ; seuil de confidentialité ; exports de listes avec permission.
**Critère de sortie** : tests de parité (§8 de PLAN_DE_TESTS) sur jeu de données de référence synthétique ; export journalisé ; pair limité à son périmètre ; mémoire bornée sur 50 000 lignes (streaming).
**Dépendances** : phase 5. **Risques** : écarts de définition vs legacy (R-04) ; atténuation : liste d'écarts attendus validée par le client. **Exigences** : EX-RAP-01..08, RG-033, 034.

### Phase 8 : Tableau de bord KPIs
**Livrables** : SCR-DSH-01/02 ; agrégats indexés et cache 60 s ; graphiques ; alertes (cas sans suivi, demandes à échéance, admin sans 2FA) ; recherche globale (Could).
**Critère de sortie** : compteurs identiques aux listes ; LCP < 2 s sur jeu volumineux ; graphiques accessibles.
**Dépendances** : phases 5 et 7. **Risques** : performance des agrégats ; atténuation : table de synthèse si besoin. **Exigences** : EX-DSH-01..05.

### Phase 9 : PWA, SEO, performance
**Livrables** : manifest valide et icônes PNG ; service worker unique (assets versionnés seulement, page hors-ligne, vidage à la déconnexion) ; invitation d'installation ; composant `<head>` (SEO, OG, JSON-LD public), `robots.txt`, `sitemap.xml`, `noindex` partout en privé ; budgets de performance, Brotli/gzip, cache immuable, images WebP/AVIF ; Lighthouse CI.
**Critère de sortie** : Lighthouse mobile > 90 aux 4 catégories sur pages publiques, Perf > 90 et Accessibilité > 95 sur écrans clés connectés ; aucun cache de page privée (test navigateur) ; aucune ressource tierce.
**Dépendances** : phases 0 à 8. **Risques** : CSP vs Livewire/Alpine (build CSP d'Alpine à vérifier avec Livewire 4) ; atténuation : spike en phase 0 et test dédié. **Exigences** : EX-PWA-01..04, EX-SEO-01..09, EX-PER-01..13, EX-ACC-01..12.

### Phase 10 : Import des données
**Livrables** : migrations 20, 21 ; commande `besypo:import-legacy` (dry-run, anonymisation, idempotence, rollback) ; services de mapping par table ([BASE_DE_DONNEES.md](BASE_DE_DONNEES.md) §10) ; file d'anomalies et écran admin ; rapport de parité ; procédure d'exploitation (sauvegarde, exécution, validation, nettoyage) ; répétition sur une copie anonymisée.
**Critère de sortie** : deux exécutions successives = même état ; rapport de parité sans écart non expliqué ; rollback validé sur copie ; refus sans `--anonymize` hors production ; aucune ligne de dump dans le dépôt ; client signe la liste des anomalies résiduelles.
**Dépendances** : phases 4, 5, 6 ; **dump legacy fourni** (Q-01) ; validation des règles de nettoyage par le client. **Risques** : R-02, R-03 ; atténuation : mapping tolérant, développement d'abord contre un dump synthétique reconstitué du code legacy. **Exigences** : EX-IMP-01..08, RG-043, 044.

### Phase 11 : Recette et durcissement
**Livrables** : revue de sécurité complète (TS-01 à TS-12, outils d'analyse, test d'intrusion interne), recette fonctionnelle UAT, accessibilité (axe-core + audit manuel clavier/lecteur d'écran), charge (100 utilisateurs), sauvegarde/restauration testée, runbook et procédure de déploiement et de retour arrière, AIPD et registre des traitements (livrés par le client avec l'appui de l'équipe), module droits des personnes et commande de rétention (EX-CNF), rotation des secrets hérités, gel de version ; **étape finale : publication des dépôts GitHub** seulement après signature de la recette.
**Critère de sortie** : 0 anomalie critique/élevée ouverte ; couverture > 80 % (100 % Policies) ; Lighthouse atteint ; recette signée par BESYP ; checklist de mise en production complète ; sauvegarde restaurée avec succès.
**Dépendances** : toutes. **Risques** : découvertes tardives, indisponibilité des testeurs ; atténuation : UAT incrémentaux en fin de chaque sprint dès la phase 4. **Exigences** : EX-CNF-01..04, EX-SEC-17..23, EX-OPS, EX-QUA.

## 5. Dépendances

```mermaid
flowchart LR
  P0[0 Socle] --> P1[1 Auth]
  P1 --> P2[2 Référentiels]
  P1 --> P3[3 Pairs]
  P2 --> P3
  P3 --> P4[4 Victimes]
  P2 --> P5[5 Cas]
  P4 --> P5
  P5 --> P6[6 Chat]
  P5 --> P7[7 Rapports]
  P7 --> P8[8 Dashboard]
  P5 --> P8
  P8 --> P9[9 PWA SEO perf]
  P4 --> P10[10 Import]
  P5 --> P10
  P6 --> P10
  P9 --> P11[11 Recette]
  P10 --> P11
```

Dépendances externes : dump legacy (phase 10), SMTP (phase 1), textes juridiques de consentement, mentions légales et rétention (phases 4 et 11), hébergement et cron (phases 9 et 11), design system (`UI_UX_DESIGN_SYSTEM.md`).

## 6. Risques du plan

| Risque | Phase | Mitigation |
|---|---|---|
| Compatibilité des paquets avec Laravel 13 / Livewire 4 | 0 | Spikes, ADR, repli sur alternative |
| Dump indisponible ou différent du modèle déduit | 10 | Mapping tolérant, rapport d'anomalies, dump synthétique de développement |
| Décisions client en attente (Q-02, Q-03, Q-08, Q-11) | 3, 5, 6 | Hypothèses explicites BRS §11, changements isolés (enums, seeders) |
| Dette de tests de sécurité en fin de projet | 11 | Tests de sécurité écrits dès chaque phase (DoD n°2) |
| Performance de listes sur champs chiffrés | 4, 5 | Tris sur colonnes non sensibles, index, limites de recherche |
| Hébergement mutualisé (files, connexions) | 9, 11 | Files en base, cron, retry de connexion |
| Fuite via jeux de test | toutes | Factories uniquement, anonymisation obligatoire |

## 7. Jalons et recette

| Jalon | Contenu | Après sprint |
|---|---|---|
| J1 Socle et accès | Phases 0 et 1 : connexion sécurisée, 2FA | S2 |
| J2 Gestion des pairs et référentiels | Phases 2 et 3 | S4 |
| J3 Dossiers | Phases 4 et 5 : déclaration et suivi de bout en bout (démonstration client) | S7 |
| J4 Pilotage | Phases 6 à 8 : chat, rapports, tableau de bord | S9 |
| J5 Finitions et données | Phases 9 et 10 | S11 |
| J6 Recette et mise en service | Phase 11, publication GitHub | S12 |

UAT : séance client à chaque jalon J2 à J5 avec les personas admin et pair ; anomalies suivies jusqu'à clôture.

## 8. Traçabilité

| Phase | Exigences | Audit traité |
|---|---|---|
| 0 | EX-ARC, EX-SEC-01..16 | SEC-C5, E1, E2, E6, E7 ; ARC-S9 |
| 1 | EX-AUT | SEC-C2, C3, E3, M7 ; ARC-S2..S4, S8 |
| 2 | EX-REF | ARC §3.2 |
| 3 | EX-PAI, EX-PAR | SEC-M7 ; ARC-S4 |
| 4 | EX-VIC | SEC-C4, E4, E5, M5 ; ARC-S5 |
| 5 | EX-CAS | SEC-C1 ; ARC §3.3 |
| 6 | EX-CHT, EX-NTF | SEC-M6 |
| 7 | EX-RAP | ARC §3.2 ; SEC-E4 |
| 8 | EX-DSH | ARC §3.2 |
| 9 | EX-PWA, EX-SEO, EX-PER, EX-ACC | FSE-S1..S10, A1..A10, P1..P6 ; SEC-M8 |
| 10 | EX-IMP | ARC §2.3 |
| 11 | EX-CNF, EX-OPS, EX-QUA | SEC-M5 ; SEC §5 |
