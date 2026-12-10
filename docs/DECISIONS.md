# DECISIONS : décisions du client et ADR techniques

Projet **besypo-laravel**. Journal des décisions, daté. Les décisions du client du **2026-12-07** sont **définitives** ; les ADR techniques (section 2) sont **à valider** par l'équipe technique et le client. Les documents concernés ont été mis à jour (voir §3).

## 1. Décisions du client (2026-12-07, définitives)

| Réf. | Décision | Effet dans le projet |
|---|---|---|
| D-01 | **Pas de mode sombre.** | Aucun thème sombre ni bascule ; une seule palette (clair). Retiré de UI_UX_DESIGN_SYSTEM, LAYOUT_INSTRUCTION, PRD (F-17), NFRS, STANDARDS. |
| D-02 | **Pas de Turnstile** (ni autre anti-robot tiers). | Protection des formulaires publics par honeypot, temps minimal et limitation de débit uniquement. |
| D-03 | **« Se souvenir de moi » : OUI.** Pairs : 30 jours. Admins et super admins : autorisé, mais cookie court (**24 h**) et **2FA toujours obligatoire** à chaque connexion complète. | `config/besypo.php` (`session.admin.remember_minutes`=1440, `session.pair.remember_minutes`=43200) ; durée appliquée à la connexion (`FortifyServiceProvider`). |
| D-04 | **Mesure d'audience : OUI**, solution respectueuse de la vie privée, sans cookie tiers, auto-hébergeable, **sous consentement**. | ADR-015 : Matomo auto-hébergé. Chargée uniquement sur les pages publiques, après clic sur « Accepter » ; inactive tant que `MATOMO_URL` et `MATOMO_SITE_ID` sont vides. Jamais dans l'espace privé. |
| D-05 | **Rôles : `super_admin`, `admin`, `pair`** (libellé métier « pair éducateur »). Le rôle `guest` est supprimé ; pas de rôle `moderateur` ni `victime`. | Seeder `RolesAndPermissionsSeeder`, enum `RoleUtilisateur`. |
| D-06 | **Les victimes n'ont PAS accès à l'application.** Le **chat est interne** au personnel (admins et pairs), jamais avec la victime. | Aucun compte victime ; `TypeConversation` = `interne` / `cas` (conversation de cas entre membres du personnel) ; `archive_victime` ne désigne que l'import de l'historique. Permissions `chat.*` accordées aux pairs. |
| D-07 | **Orientation sexuelle et identité de genre : collectées** (donnée sensible). | Chiffrées (cast `encrypted`), **consentement écrit explicite**, champ facultatif, **jamais exporté par défaut** (permission `victimes.exporter_donnees_sensibles`, réservée au super admin et non cochée par défaut dans les exports). Non collectées pour les mineurs (voir PROPOSITION_MINEURS). |
| D-08 | **Consentement ÉCRIT** : case + date + version du texte + pièce signée téléversable (stockage privé). | Tables `textes_consentement` / `consentements` (phases 4) ; pièce signée dans `pieces_jointes` (disque privé). |
| D-09 | **Politique de session** : admin verrouillage 10 min, expiration 30 min ; pair verrouillage 15 min, expiration 60 min. | `config/besypo.php` ; middleware `AppliquerPolitiqueSession` (état serveur) ; durée absolue 8 h (admin) / 12 h (pair). |
| D-10 | **Rétention ILLIMITÉE.** | ADR-012 : paramètre configurable, `null` = conservation illimitée par défaut, aucune purge automatique. **Risque légal signalé** ci-dessous. |
| D-11 | **Masquage rapide de l'écran pour les pairs : OUI.** | ADR-013 (comportement exact). |
| D-12 | **Hébergement cPanel mutualisé** : pas de démon, files via cron, pas de Reverb obligatoire, pas de Node en production, assets compilés commités ou construits en CI. | ADR-014 + `docs/DEPLOIEMENT_CPANEL.md`. |
| D-13 | **Victimes mineures : une proposition.** | `docs/PROPOSITION_MINEURS.md` (à valider par un juriste). |
| D-14 | Statuts de cas : `ouvert`, `en_cours`, `transmis`, `clos`. Les noms de tables et de colonnes de `BASE_DE_DONNEES.md` font foi (identifiant public = **ULID**, tables en français). | Enum `StatutCas` ; `docs/instructions/` alignés (voir §3). |

### Risque légal de la rétention illimitée (D-10) : à réévaluer par le client

Le principe de **limitation de la conservation** (RGPD art. 5.1.e ; loi béninoise sur la protection des données à caractère personnel, code du numérique, contrôle de l'**APDP**) exige que les données identifiantes ne soient conservées **que le temps nécessaire** à la finalité. Une conservation illimitée de données de victimes de violences, y compris sensibles (orientation sexuelle, identité de genre, santé), expose BESYP à : sanction ou injonction de l'autorité, impossibilité de justifier la durée en cas de contrôle ou de demande d'effacement, et aggravation de l'impact d'une fuite. Atténuations déjà en place : chiffrement des champs sensibles, journal d'accès, droit à l'effacement traité à la demande (phase 11), sauvegardes chiffrées. **Recommandation** : fixer au moins une durée par catégorie (dossier clos, messages, journal) avec le juriste ; le paramètre existe déjà (`retention.*_mois`, `RETENTION_*_MOIS`) et il suffira de le renseigner puis d'ajouter la commande de purge/anonymisation (EX-CNF-03, phase 11) qui n'existe volontairement pas encore.

## 2. ADR techniques (à valider)

### ADR-001 : versions et compatibilité (vérifiées dans `vendor/`)
Installé et vérifié sur **Laravel 13.45.0, PHP 8.3.30, Livewire 4.4.11** :

| Paquet | Version retenue | Compatibilité constatée |
|---|---|---|
| laravel/fortify | 1.44.0 | Compatible Laravel 13 (installé, routes enregistrées). Embarque `laravel/passkeys` 0.3.0 (inutilisé, fonction `passkeys` désactivée). |
| spatie/laravel-permission | 8.6.0 | « Laravel 12 and up » : compatible. `hasRole()` charge les rôles par `loadMissing` : pas d'exception avec `preventLazyLoading`. |
| spatie/laravel-activitylog | 4.12.3 | Compatible. Migrations publiées puis fusionnées en une seule (colonnes `event`, `batch_uuid`, `ip`, `route`). |
| pestphp/pest | 4.7.8 (+ plugin-laravel, plugin-livewire 4.1.0, arch intégré) | Compatible. Pest impose phpunit/phpunit **12.5.33** (le squelette demandait ^12.5.12 : respecté). |
| larastan/larastan | 3.16.0 (phpstan 2.4.0) | Compatible. |
| laravel/pint | 1.x (déjà au squelette) | Compatible. |
| sweetalert2 | 11.26.26 (npm) | Utilisé en import dynamique, build ESM **sans** injection de style (voir ADR-006). |
| tailwindcss / vite | 4.x / 8.4 | Compatibles (déjà au squelette). |
| barryvdh/laravel-dompdf | 3.1.2 (dompdf 3.1.6) | Compatible Laravel 13, installé ; utilisé en phase 7 (rapports PDF). |
| openspout/openspout | 5.3.0 | Compatible, installé ; utilisé en phase 7 (exports XLSX/CSV en flux, mémoire bornée). |

Aucune incompatibilité bloquante constatée. Incidents d'outillage : téléchargements Composer interrompus par « Permission denied » sur des fichiers temporaires de `vendor/composer` (réessais suffisants, cause probable : antivirus Windows) ; `optimize-autoloader` désactivé dans `composer.json` pour le développement (génération de plus de 100 s sur ce poste) : la production exécute `composer install --no-dev --optimize-autoloader`.

### ADR-002 : Fortify plutôt qu'une authentification maison
Fortify fournit connexion, 2FA TOTP + codes de secours, reset à jeton, vérification e-mail. Personnalisations : chemins français (`config/fortify.php` `paths`), `Fortify::authenticateUsing` (message neutre, hash factice pour égaliser le temps, statut, verrouillage progressif 5 échecs = 15 min puis 10 = 60 min), réponses de reset neutres (pas d'énumération), pas de `Features::registration()` (aucune route d'inscription en phase 0 ; l'inscription du pair en 3 étapes est la phase 1).

### ADR-003 : rôles et permissions
spatie/permission pour les rôles et permissions, Policies pour la portée par objet (phases 3 à 5). Un seul rôle par utilisateur. `Gate::before` donne tout au `super_admin`. Matrice de ROLES_ET_PERMISSIONS §3 seedée (sans la colonne modérateur).

### ADR-004 : tests et qualité
Pest 4 (tests Feature, Architecture `arch()`), SQLite en mémoire pour la vitesse (`phpunit.xml`), contrôle de fuite de mot de passe désactivé en test (`PASSWORD_CHECK_BREACHES=false`). Pint (PSR-12 Laravel), Larastan niveau 5 en phase 0 puis relevé jusqu'à 8 (DoD), `composer audit`, `npm audit`.

### ADR-005 : API Livewire 4 vérifiées dans `vendor/livewire/livewire` (corrections de la documentation)
| Document | Citation Livewire 3 | Réalité Livewire 4.4 | Correction |
|---|---|---|---|
| TOAST §4, THREESTEP §5 | `Livewire.hook('request', ({fail}) => …)` | Toujours déclenché (compatibilité) mais l'API v4 est `Livewire.interceptRequest(({request, onError, onFailure, onResponse…}) => …)` | Remplacé par `interceptRequest` + `onError(({response, preventDefault}))` (implémenté dans `resources/js/toast.js`). |
| LAYOUT §1-2 | Layout de page `layouts.app` ; « Alpine.plugin dans app.js via livewire:init » | v4 : layout par défaut `layouts::app` (clé `component_layout`) ; Livewire fournit Alpine ; événements `livewire:init`, `livewire:navigated`, `livewire:navigating` confirmés ; composants Alpine à déclarer sur `alpine:init` | Layouts = composants Blade anonymes `components/layouts/*` (ADR-020). |
| SECURITE_LOGIN R-HDR-1 | `@alpinejs/csp` à brancher soi-même | v4 embarque le build CSP : `config/livewire.php` `'csp_safe' => true` (`livewire.csp.js`) ; le nonce est lu via `Vite::cspNonce()` | Remplacé par `csp_safe`. |
| LAYOUT §4 | `data-livewire-progress-bar` | La barre est pilotée par l'attribut `data-no-progress-bar` sur la balise script et la config `navigate.show_progress_bar` | Mention supprimée. |
| UI_UX, divers | `wire:model.blur`, `.live.debounce`, `wire:navigate.hover`, `@persist`, `#[Locked]`, `#[Url(as:)]`, `#[Computed]`, `#[Lazy]`, `#[Layout]`, `#[Title]` | Tous présents en v4 (`wire:navigate.hover` confirmé dans le JS) ; **`wire:model` est différé par défaut en v4** (équivalent de l'ancien `.defer`), `.live` pour l'envoi immédiat | Aucune correction de syntaxe ; rappel ajouté. |

### ADR-006 : CSP stricte sans `unsafe-inline` ni `unsafe-eval`
Nonce par requête (`Vite::useCspNonce()`), build CSP d'Alpine (`csp_safe`) : **pas d'expression inline complexe** dans les vues (objets littéraux, négations, appels de fonctions) ; la logique vit dans des composants `Alpine.data()` (`shell.js`). **Aucun attribut `style=""`** dans les vues (testé). SweetAlert2 est importé depuis `sweetalert2.esm.js` (variante sans injection de balise `<style>`), sa feuille est incluse dans `app.css`. Les URL d'asset Vite n'ont pas de `time()`.

### ADR-007 : identifiants publics = ULID
`BASE_DE_DONNEES.md` (colonne `ulid`, 26 caractères) fait foi ; les mentions `uuid` de `docs/instructions/` sont remplacées. Exception : la table `notifications` de Laravel garde une clé `uuid`.

### ADR-008 : « Se souvenir de moi » et sessions longues
Le cookie « remember » est un deuxième facteur de risque : durée 24 h pour les admins (2FA exigée à chaque connexion complète, donc pas de contournement durable), 30 jours pour les pairs. À la reprise par cookie, la politique d'inactivité repart de zéro mais le verrouillage et la durée absolue (8 h / 12 h) s'appliquent. Le cookie de session reste `HttpOnly`, `SameSite=Lax`, `Secure` en production ; en production `SESSION_COOKIE=__Host-besypo_session`.

### ADR-009 : verrouillage de session côté serveur
Le verrouillage n'est **pas** qu'une superposition JavaScript : l'état `verrouille` est stocké dans la session serveur et toutes les routes (sauf déverrouillage, déconnexion, masquage) redirigent vers `/verrouillage` (423 en JSON/Livewire). Le script `idle-lock.js` ne fait qu'anticiper l'échéance et envoyer un ping d'activité par minute. Conséquence : un brouillon Livewire non envoyé est perdu au verrouillage (la page est remplacée) ; à reconsidérer en phase 3 (formulaires longs) si le client l'exige.

### ADR-010 : limitation de débit
Connexion : 5/min par e-mail+IP, 30/min par IP, verrouillage de compte progressif ; 2FA 5/min ; déverrouillage 5 échecs puis déconnexion ; reset : 6 / 15 min par IP et 3 / h par adresse (middleware `LimiterDemandesReinitialisation`) en plus du plafond du broker (1/min). Réponses 429 neutres. En production, le cache de limitation est `database` (pas `file`).

### ADR-011 : orientation sexuelle et identité de genre
Collecte validée par le client (D-07). Mesures : champ facultatif, case de consentement dédiée en plus du consentement général, chiffrement applicatif, absence des exports et des e-mails/notifications/chat, accès journalisé, permission distincte. Phase 4 : tests de chiffrement (valeur illisible en base) et d'exclusion des exports.

### ADR-012 : rétention illimitée par défaut
`config/besypo.php` `retention.*` = `null` (illimité), table `parametres` `retention.*_mois` nulle, aucune commande ni tâche planifiée de purge. Voir le risque légal en §1.

### ADR-013 : masquage rapide (comportement exact)
Bouton « Masquer » dans la barre du haut et raccourci **Alt + Maj + M** (gabarit `app`, pairs et admins). À l'activation : (1) sans aucune requête préalable, l'application est remplacée par un écran neutre vide (« Document », titre d'onglet « Document ») ; (2) une requête `POST /session/masquer` verrouille la session côté serveur ; (3) la page est remplacée (`location.replace`, sans entrée d'historique) par l'écran de verrouillage **neutre** (sans nom ni logo) qui demande le mot de passe. **Ce n'est pas un bouton « Quitter vite »** : aucune déconnexion, aucune navigation vers un site externe, aucune apparence trompeuse (l'écran ne prétend pas être une autre application). Limites assumées : l'historique et les onglets restent visibles dans le navigateur ; le titre de l'onglet et l'icône peuvent trahir le site jusqu'à la redirection ; si le réseau est coupé, l'écran est masqué mais le verrou serveur n'est posé qu'au retour du réseau. Formation des pairs recommandée.

### ADR-014 : cPanel mutualisé
Pas de démon : files en base, planificateur déclenché par **un cron par minute** (`php artisan schedule:run`), qui lance `queue:work --stop-when-empty --max-time=50` ; pas de Reverb (chat par `wire:poll.visible`, phase 6) ; pas de Node en production : **`public/build` est commité** (retiré du `.gitignore`) ; l'application vit hors de `public_html` (variante A) ou est protégée par un `.htaccess` racine (variante B). Détails et sauvegardes dans `docs/DEPLOIEMENT_CPANEL.md`.

### ADR-015 : mesure d'audience = Matomo auto-hébergé
Critères : sans cookie tiers, données chez BESYP, consentement. **Matomo** (PHP + MySQL) s'installe sur cPanel (sous-domaine dédié), contrairement à Plausible CE (Elixir + ClickHouse) et Umami (Node), incompatibles avec un hébergement mutualisé. Mise en œuvre : bandeau de consentement (public uniquement, cookie `bp_consent` 6 mois), traceur chargé après acceptation (`setConsentGiven`), IP anonymisée à configurer côté Matomo (2 octets), CSP étendue au seul domaine Matomo configuré. Alternative sans consentement possible (Matomo en mode sans cookie) à étudier avec le juriste/l'APDP.

### ADR-016 : sauvegardes (à documenter, procédure dans DEPLOIEMENT_CPANEL)
Cron quotidien `mysqldump` compressé et **chiffré** (GPG ou `openssl enc`, clé hors serveur), rotation 35 jours, copie hors hébergement ; `APP_KEY` sauvegardée séparément (hors dépôt) : sans elle, les champs chiffrés sont perdus. Restauration testée en phase 11.

### ADR-017 : Laravel Boost
`CLAUDE.md` et `AGENTS.md` du squelette demandent d'installer Laravel Boost (`composer require laravel/boost --dev` puis `boost:install`). **Non installé** : outil d'assistance interactif qui réécrit ces fichiers, hors périmètre de la phase 0. À décider.

### ADR-018 : mineurs
Voir `docs/PROPOSITION_MINEURS.md` (à valider par un juriste).

### ADR-019 : Larastan et niveau d'analyse
Niveau 5 en phase 0 (`phpstan.neon`), à relever niveau par niveau jusqu'à 8 au fil des phases (DoD).

### ADR-020 : emplacement des gabarits
`LAYOUT_INSTRUCTION` prévoyait `resources/views/layouts/*` ; les gabarits sont des composants Blade anonymes `resources/views/components/layouts/{base,public,auth,app}.blade.php`, utilisables en `<x-layouts.app>` par les pages Blade et par `#[Layout('layouts.app')]` pour Livewire. Sous-composants dans `components/layout/*` et `components/ui/*`.

## 2 bis. Décisions de la session du 2026-12-08 (phase 1)

| Réf. | Décision | Effet |
|---|---|---|
| D-15 | **Inscription du pair avec vérification de l'e-mail puis approbation par un admin avant tout accès.** | Compte `en_attente` créé à la fin de l'étape 3 ; seule l'approbation passe le statut à `actif` ; refus = statut `archive` + motif (e-mail à la personne) ; la même adresse ne peut pas se réinscrire (réponse neutre). Une adresse non vérifiée ne peut pas être approuvée. |
| D-16 | **Audience : Matomo unique, auto-hébergé (recommandé).** | Reconduit ADR-015 ; aucune intégration en phase 1 (seulement la configuration `besypo.analytics`). |
| D-17 | **Laravel Boost non installé** malgré la demande de `CLAUDE.md`/`AGENTS.md`. | Reconduit ADR-017 : il réécrit les fichiers d'instructions du dépôt. |
| D-18 | **Chiffres inchangés** : verrouillage 10 min (admin) / 15 min (pair), expiration 30/60 min, remember 24 h / 30 j, délai de réponse annoncé 48 h ouvrées (à valider). | Aucune modification de `config/besypo.php` sur ces valeurs. |

### ADR-021 : inscription sans énumération
THREESTEP §1 prévoyait un message d'unicité neutre à l'étape 2. Or une erreur à l'étape 2 distingue déjà un compte existant d'un compte nouveau. Retenu : **aucune vérification d'unicité avant l'étape 3** ; à l'envoi, que l'adresse ou le téléphone existent ou non, l'écran est identique (redirection vers « Vérifiez votre e-mail ») ; en cas de doublon rien n'est créé et le titulaire de l'adresse reçoit un e-mail d'information (`InscriptionNonAboutie`). Un hachage est toujours calculé pour égaliser le temps.

### ADR-022 : vérification d'e-mail sans connexion
Fortify `emailVerification` désactivé : la vérification exige d'être connecté, or le compte n'est pas encore approuvé. Routes maison `verification.notice|verify|send` (mêmes noms, donc le middleware `verified` continue de fonctionner) : lien signé 60 min, rejouable sans effet, renvoi limité à 6/h par IP + adresse, réponse neutre. Les administrateurs ne sont prévenus (base + e-mail) qu'une fois, après vérification.

### ADR-023 : état du formulaire d'inscription
Le mot de passe n'est jamais écrit en session ni journalisé ; il vit dans l'état du composant Livewire (jeton signé, vidé après l'envoi) donc doit être ressaisi après un rechargement. Identité et e-mail sont gardés en session. Anti-robot sans service tiers (D-02) : champ piège, délai minimal de 3 s (chronomètre `#[Locked]`), 5 envois/h par IP.

## 2 ter. Décisions de la session du 2026-12-08 (phase 2 : données)

| Réf. | Décision | Effet |
|---|---|---|
| D-19 | **Refus d'inscription réversible** : un admin peut réautoriser une demande refusée. | Remplace la clause « la même adresse ne peut pas se réinscrire » de D-15 : l'action `ReautoriserDemandeInscription` remet la demande et le compte en `en_attente` (toujours sans accès), le motif précédent reste au journal, une nouvelle décision est requise. |
| D-20 | **Rétention illimitée, orientation et identité de genre collectées (chiffrées, facultatives), mineurs selon PROPOSITION_MINEURS, victimes sans accès** : confirmés. | `retention.*` nul au seeder ; deux colonnes chiffrées distinctes ; `tranche_age` calculée, jamais d'orientation ni d'identité de genre pour un mineur ; dossier de mineur ouvert aux admins habilités (`victimes.consulter_mineurs`) et aux pairs formés. |

### ADR-024 : lecture du dump en PHP, sans schéma de transit
BASE_DE_DONNEES §10.2 prévoyait de restaurer le dump dans un schéma `besypo_legacy_<run>` via le client `mysql`. Retenu : un lecteur de dump en flux (`SourceDumpSql`) qui n'interprète que CREATE TABLE et INSERT. Avantages : aucune donnée réelle non chiffrée écrite dans une base intermédiaire, pas de client `mysql` ni de droit `CREATE DATABASE` (cPanel), testable sans MySQL. Limite : dump `mysqldump` standard attendu ; un schéma déjà chargé reste lisible par `--connexion`.

### ADR-025 : doublons détectés sur la source, pas sur la base
La détection des e-mails et téléphones en double s'appuie sur la première occurrence dans la source (par identifiant). Le résultat est donc identique en mode anonymisé et ne dépend pas de l'état de la base ; un compte déjà présent en base avec la même adresse reste un doublon en mode non anonymisé (aucune reprise de compte).

### ADR-026 : aucune promotion automatique en admin
L'option `--admin-emails` de BASE_DE_DONNEES §10.2 n'est pas implémentée (consigne client). Les comptes `pair` legacy deviennent `pair`/`en_attente` sans mot de passe ; tous les autres sont archivés sans rôle.

### ADR-027 : alias polymorphes
`Relation::morphMap` (non strict) : `victime`, `cas`. Les modèles des paquets (rôles, journal, notifications) gardent leurs noms de classe.

## 2 quater. Décisions de la session du 2026-12-08 (phase 3 : pairs)

| Réf. | Décision | Effet |
|---|---|---|
| D-21 | **Réaffectation = transfert complet, sans validation tierce** (hypothèse Q-10, à confirmer par BESYP) : toutes les victimes dont le pair est référent et tous ses cas (clos compris, supprimés logiquement compris) passent au pair cible, par un administrateur, en une transaction journalisée. | Aucun dossier ne reste chez un pair qui ne voit plus la victime. Cible : pair actif, distinct ; si des dossiers de mineurs sont transférés, la cible doit avoir la formation « mineurs » attestée. Les suivis gardent leur auteur. |
| D-22 | **Archivage bloqué par les cas non clos ET par les victimes rattachées** (RG-013 cite les deux ; MSG-PAI-01 ne cite que les cas). | Message : « Ce pair est responsable de N cas non clos et référent de M personnes accompagnées : réaffectez-les d'abord. » |
| D-23 | **La formation « mineurs » est attestée par un administrateur sur la fiche du pair** (PROPOSITION_MINEURS §4 et §7) : action journalisée, réversible. | Colonne `users.formation_mineurs_validee_le` ; sans elle, `Victime::peutConsulterMineurs()` refuse le pair. Le renouvellement annuel proposé n'est pas automatisé. |

### ADR-028 : gestion des comptes (UserPolicy)
`UserPolicy` n'accepte comme cible qu'un compte **pair** (un administrateur ne gère ni les admins ni les super admins : gouvernance hors phase 3) et jamais soi-même. Les routes et les composants renvoient 404 pour une cible qui n'est pas un pair. `Gate::before` laisse passer le super admin, mais les Actions refusent aussi toute action sur soi-même. Les identifiants exposés sont des ULID ; les propriétés Livewire d'identité sont verrouillées.

### ADR-029 : invitation
Compte créé `en_attente`, sans mot de passe, rôle `pair`. Jeton de 48 caractères, **seul son SHA-256 est stocké**, valable 72 h, usage unique, renvoi = anciennes invitations invalidées. `/invitation/{jeton}` : message identique pour tout lien invalide ; mot de passe (règles communes), trois engagements de la charte (version et date stockées), e-mail marqué vérifié, compte actif. La 2FA n'est pas une étape de cette page : elle est exigée dès la première connexion si le paramètre `securite.double_facteur_pairs` vaut `obligatoire` (sinon recommandée), les admins y étant toujours soumis.

### ADR-030 : paramètres appliqués sans redéploiement
`Parametres` devient un singleton qui lit toute la table en une requête, mise en cache 5 min, invalidée à chaque écriture. Appliqués : délais de verrouillage sur inactivité (admin 5 à 60 min, pair 5 à 120 min ; l'expiration suit d'au moins 10 min), échecs avant blocage (3 à 10), 2FA des pairs. Seuil de confidentialité et photos sont enregistrés pour les phases 4 et 7. `ParametresSeeder` n'écrase plus une valeur déjà réglée. Clés alignées sur l'import legacy (`organisation.nom`, `.site`, `.url`, `.email`...).

### ADR-031 : confirmations en `<dialog>` (REMPLACÉ par ADR-032 en phase 4)
Les confirmations (suspension, archivage, réaffectation, 2FA) utilisent la modale `<dialog>` du socle (comme la phase 1) plutôt que SweetAlert2 : focus piégé, Échap, retour du focus. SweetAlert2 reste réservé aux toasts. La réinitialisation de la 2FA redemande le mot de passe de l'administrateur (5 essais par 15 minutes).
## 2 quinquies. Décisions de la session du 2026-12-09 (phase 4 : victimes)

| Réf. | Décision | Effet |
|---|---|---|
| D-24 | **Décisions provisoires de la phase 3 confirmées pour l'implémentation** (en cours de validation par l'utilisateur, une par une) : réaffectation = tout transféré (D-21) ; archivage bloqué par cas non clos ET victimes rattachées (D-22) ; formation « mineurs » attestée par un administrateur (D-23) ; 2FA exigée dès la première connexion quand le paramètre « obligatoire » est choisi (middleware `2fa.required`) ; réautorisation d'une demande refusée = rouvre la même demande (D-19). | Tout est paramètre, constante ou Action isolée : `securite.double_facteur_pairs`, `ReaffecterDossiersPair`, `ChangerStatutPair`, `Victime::peutConsulterMineurs()`, `ReautoriserDemandeInscription`. Aucun changement de code nécessaire si la décision change, sauf le texte des messages. |
| D-25 | **Un dossier de mineur ne peut être ouvert que par un utilisateur habilité** (admin avec `victimes.consulter_mineurs`, pair à formation attestée) ; un pair non formé ne peut pas en créer. Pour un mineur : consentement du représentant légal (nom et lien obligatoires), texte « mineur », aucune photo, aucune orientation ni identité de genre, initiales dans les listes, aucun e-mail ne le nomme. | `VictimeForm`, `EnregistrerVictime`, `GererPiecesJointes`, `ConsentementRetire` (sans code pour un mineur). Contexte de protection, signalement et mesures de protection (PROPOSITION_MINEURS §3 et §5) restent à faire avec la phase 5. |
| D-26 | **Suppression d'une victime = niveau N3** (MODAL_DELETE_POPUP_WARNING) : motif obligatoire, saisie du code VIC, case « Je comprends », puis mot de passe (5 essais par 15 min). Les cas de la victime sont supprimés logiquement avec elle (même horodatage) et restaurés avec elle ; un cas supprimé séparément avant reste supprimé. | `SupprimerVictime`, `Victimes\Fiche`. |
| D-27 | **Retrait de consentement** : nouvelle ligne `accorde = false` (ajout seul), fiche marquée « sans consentement », notification aux administrateurs (base et e-mail, code VIC seulement). Un nouveau recueil rouvre le consentement. | `GererConsentement`, `ConsentementRetire`. |
| D-28 | **Photo de profil du pair (EX-PAI-05)** : toujours possible, indépendante du paramètre « photos des victimes » ; privée, visible de l'intéressé et des administrateurs. | `GererPhotoProfil`, `Profil\Photo`. |
| D-29 | **Notifications e-mail de statut de compte** (suspension, réactivation, archivage, restauration) : objet et phrase neutres, jamais de motif ni de nom d'administrateur ; une panne de messagerie ne défait pas le changement. | `StatutCompteModifie`, `ChangerStatutPair`. |
| D-30 | **Perte de clé (R-08)** : `APP_KEY` chiffre les champs, `BESYPO_HASH_KEY` calcule les empreintes de recherche. Les deux sont sauvegardées hors serveur, séparément des sauvegardes de base. Perdre `APP_KEY` = identités illisibles ; changer `BESYPO_HASH_KEY` = recherche par nom, téléphone et e-mail et détection de doublons à recalculer. | Procédure dans DEPLOIEMENT_CPANEL §« Clés ». |

### ADR-032 : confirmations en SweetAlert2 (remplace ADR-031 pour les confirmations)
MODAL_DELETE_POPUP_WARNING et TOAST_INSTRUCTION prescrivent SweetAlert2 pour toute confirmation de suppression ou d'action sensible. ADR-031 (`<dialog>`) est donc abandonné pour les confirmations : `resources/js/confirm.js` lit `data-swal` (JSON fabriqué par `App\Support\Confirmation`, bouton `<x-ui.confirm-btn>`), ouvre la fenêtre (focus initial sur « Annuler », Annuler à gauche, Échap et clic extérieur annulent, textes posés en texte brut), puis appelle la méthode Livewire du composant parent avec les valeurs saisies (`executer($action, $valeurs)`) ou soumet le formulaire parent. Les contrôles restent côté serveur (Policy, règles métier, mot de passe). Le `<dialog>` natif (`x-ui.modal`) reste réservé aux petits formulaires de saisie (référentiel, nouveau consentement). Niveaux : N1 simple, N2 avec case « Je comprends », N3 avec saisie du code, puis mot de passe.

### ADR-033 : fichiers privés
`FichiersPrives` (disque `local` = `storage/app/private`, jamais sous le webroot) : type déterminé par le contenu (finfo), 5 Mo, nom d'origine refusé si une extension exécutable apparaît à n'importe quelle position (`photo.php.jpg`), images décodées puis ré-encodées (EXIF et charge utile ajoutée supprimés), PDF refusé s'il contient JavaScript, lancement, fichier incorporé ou action automatique, chemin généré (`pieces/<type>/<aaaa>/<mm>/<ulid>.<ext>`), nom d'origine chiffré en base. Téléchargement par `PieceJointeController` seulement : autorisation par `PieceJointePolicy` (404 sinon), `nosniff`, `no-store`, journal d'accès. Retirer une pièce supprime aussi le fichier (minimisation).

### ADR-034 : périmètre des victimes
Les routes `/pair/victimes` et `/admin/victimes` servent les mêmes composants : la zone est déduite du rôle (jamais de l'URL), les propriétés `zone` et `ulid` sont verrouillées, chaque requête relit la fiche par `Victime::visiblePar($utilisateur)` : hors périmètre ou mineur sans habilitation = 404 (jamais 403), même pour une action Livewire. Une fiche supprimée n'est visible que des administrateurs (corbeille). Recherche : code, ville ou nom EXACT par empreinte (« Prénom Nom » dans un sens ou l'autre) ; le tri ne porte que sur des colonnes non chiffrées. Listes : initiales pour un mineur.

### ADR-035 : Larastan niveau 8
`phpstan.neon` passe au niveau 8 pour tout `app`, `routes` et `database` ; les anciennes violations (Inscription, TableauDeBord, ContexteImport, notifications, contrôleur de session, fabriques) sont corrigées par des types, jamais par des `@phpstan-ignore` ni une baseline.

## 2 sexies. Décisions de la session du 2026-12-09 (phase 5 : cas et suivi)

| Réf. | Décision | Effet |
|---|---|---|
| D-31 | **Décisions D-21 à D-24 confirmées par l'utilisateur** : réaffectation = tout transféré ; archivage bloqué par cas non clos ET victimes ; formation « mineurs » attestée par un administrateur ; 2FA dès la première connexion selon le paramètre ; la victime n'accède jamais à l'application. | Aucun changement de code. |
| D-32 | *(amendé par D-45)* **Le pair responsable d'un cas est, par défaut, le pair référent de la personne** (pas de choix libre à la déclaration). Un cas ne se sépare jamais de sa fiche : le changement de référent (D-21) emporte les cas. | `DeclarerCas` ; référent inactif = déclaration refusée avec message. |
| D-33 | *(amendé par D-46 : exception justifiée)* **Pas de nouvelle information sans consentement actif** : déclaration d'un cas et ajout d'un suivi refusés si le consentement est retiré ; un changement de statut reste possible. | `DeclarerCas`, `AjouterSuivi`, `ActionCasRefusee::sansConsentement`. |
| D-34 | *(amendé par D-44 et D-47 : statuts finaux, clôture d'âge non précisé par un admin)* **Un cas clos est en lecture seule** (modification, suivi, pièces refusés) pour tous, administrateurs compris ; la réouverture (admin, motif) le rend de nouveau modifiable. Clore exige un motif ; clore est refusé tant que l'âge de la personne est « non précisé » (PROPOSITION_MINEURS §1). | `ChangerStatutCas`, `ModifierCas`, `AjouterSuivi`, `GererPiecesCas`. |
| D-35 | **Chaque changement de statut laisse un suivi technique** (qualification « Changement de statut » ou « Réouverture du cas », motif chiffré dans le texte) : la chronologie reste complète et le journal ne garde que « de » et « vers ». | `ChangerStatutCas`. |
| D-36 | **Masquage d'un suivi** : admin seulement, motif obligatoire, réversible ; le contenu n'est jamais détruit ; le pair voit « masqué par un administrateur » sans le contenu. | `MasquerSuivi`, `SuiviCasPolicy` inchangée (aucune modification ni suppression pour personne). |
| D-37 | **Pièces jointes d'un cas** : documents seulement (pas de photo), 20 au maximum, retrait par l'administrateur ou par la personne qui a ajouté la pièce ; lecture seule une fois le cas clos. | `GererPiecesCas`, `PieceJointePolicy`. |
| D-38 | **Mineurs, ce qui est fait sans avis juridique** : indicateur « danger imminent » (tous les cas), mesures de protection (texte chiffré), contexte de protection de la personne (scolarisation, situation familiale, adulte de confiance : facultatifs, chiffrés, mineurs seulement), rubrique « signalement effectué » en simple trace (date, autorité, référence ; admin seulement). **Non fait, en attente du juriste** : obligation, délai et rappel de signalement, administrateur référent protection de l'enfance, procédure d'exception de consentement, fiche réflexe et numéros d'urgence, renouvellement annuel de la formation. | Migration `2026_12_09_000001`, `EnregistrerSignalement`, `VictimeForm`. |
| D-39 | **Récit affiché à la demande** : bouton « Afficher le récit » qui journalise (`cas.recit_consulte`), propriété Livewire verrouillée ; l'ouverture du formulaire de modification journalise aussi. Les listes ne montrent jamais de récit. | `Cas\Fiche`, `Cas\Formulaire`. |
| D-40 | **Onglet Messages de la fiche cas reporté à la phase 6** (la messagerie n'existe pas encore). | Fiche à 5 onglets. |

### ADR-036 : machine d'états et verrouillage
`Domain/Rules/TransitionsStatutCas` (ouvert -> en_cours -> transmis ; ouvert|en_cours|transmis -> clos ; clos -> en_cours) ne connaît aucune donnée. `ChangerStatutCas` relit le cas sous `lockForUpdate` : deux clics simultanés ne produisent qu'une transition. La date de clôture suit le statut (contrainte CHECK `clos_le` respectée). Les Actions revérifient la Policy (`Gate::forUser`) : une Action appelée hors d'un composant reste protégée.

### ADR-037 : numérotation sous concurrence
`GenerateurNumero` (verrou de ligne sur `sequences_numeros`) est éprouvé sur MySQL par `scripts/e2e/concurrence_cas.php` : 10 processus x 10 cas = 100 numéros distincts, plus la contrainte d'unicité `cas.numero`.

## 2 septies. Décisions de la session du 2026-12-09 (refonte : design system Ganho)

| Réf. | Décision | Effet |
|---|---|---|
| D-41 | **Adoption de la charte graphique GANHO v1.0** (remplace les jetons de `besyp-refonte`). Le nom de l'application reste « BESYPO Observatoire ». | `resources/css/app.css`, gabarits, e-mails, favicons, manifeste. |
| D-42 | **Pas de mode sombre dans l'espace administrateur** (décision utilisateur, confirmée). Les jetons sombres de la charte sont présents (`:root[data-theme='dark']`) mais aucun interrupteur n'existe ; rien n'est activé tant qu'une décision n'est pas prise pour l'espace pair. | Aucune bascule, aucun code JS. |
| D-43 | **Le masquage rapide (Alt+Maj+M) reste sans aucune marque** : écran vide « Document », icône d'onglet vide (`data:,`), pas de filet spectre, pas de logo. Le verrouillage « normal » est restylé (icône cadenas, marque). | `layouts/base` (`neutre`), `.neutral-screen`. |

### ADR-038 : adoption de la charte Ganho
**Contexte.** Le design reprenait les jetons de `besyp-refonte` (violet = action, cartes 28 px, Montserrat partout). La charte Ganho v1.0 (`design-system/`) définit l'identité du réseau et ses composants.
**Décision.** (1) Jetons `--gn-*` copiés tels quels dans `@theme static` (Tailwind 4) ; une passerelle `@theme inline` fait pointer les utilitaires (`bg-paper`, `text-ink`, `bg-night`…) vers les jetons sémantiques. (2) Indigo = seule couleur d'action (boutons, liens, focus, état actif) ; violet, bleu, vert, orange = décor et statuts ; rouge SOS `#C8200E` réservé à la suppression, au refus et aux erreurs ; spectre = décor (filet 4 px, bandes), jamais porteur d'information. (3) Montserrat 800 pour les titres, Arial pour le texte courant, polices auto-hébergées. (4) Rayons 10 / 20 / 32 px (20 dans l'application, 32 sur public, auth et fenêtres), boutons en pastille 48 px, cartes sans liseré coloré latéral, volet « marque » Nuit avec cadre en arche sur l'authentification. (5) Les noms de classes `bp-*` sont conservés (API interne des vues et des tests) mais implémentés avec les jetons Ganho ; aucune logique, route ni policy modifiée.
**Écarts assumés par rapport à la charte.** Bordure des champs `#7D7794` (4,25 : 1) au lieu de `--gn-line`, trop pâle pour WCAG 1.4.11 ; texte d'avertissement orange `#A84300` (l'orange `#F66100` échoue sur blanc) ; corps de texte 16 px (la charte admet 15 px dans les applications). Le logo GANXÔ (réseau) est utilisé dans une application BESYP : **à valider**.
**Conséquences.** Une seule feuille de style (77 Ko, 15 Ko gzip, budget 40 Ko) ; e-mails Laravel republiés (`resources/views/vendor/mail`) aux couleurs Ganho avec bandeau Nuit, logo PNG et filet spectre en cellules de tableau.

## 2 octies. Décisions de la session du 2026-12-10 (phase 5 bis : attribution, consentement justifié, statuts)

Validations de l'utilisateur sur la phase 5 (cas). Elles **amendent** D-32, D-33 et D-34 (les lignes d'origine restent en place, historique oblige).

| Réf. | Décision | Effet |
|---|---|---|
| D-44 | **Huit statuts de cas** : ouvert, en_cours, transmis, clos (existants) + **en_attente**, **oriente** (orienté/référé), **perdu_de_vue**, **abandonne** (refus de la personne). Finalité de chaque statut = `StatutCas::finalite()` (enum documenté, seul endroit à modifier) : **perdu_de_vue, abandonne et clos sont FINAUX** (lecture seule pour tous, motif obligatoire à l'entrée, réouverture réservée à un administrateur avec motif, vers en_cours) ; **en_attente et oriente sont INTERMÉDIAIRES** (réversibles par le pair responsable, motif facultatif). Les huit statuts comptent dans les statistiques (onglets et indicateurs de la liste). **Q-11 : liste validée par l'utilisateur, à confirmer par l'observatoire.** | `StatutCas`, `FinaliteStatut`, `TransitionsStatutCas`, migration `2026_12_10_000001`. Matrice : ouvert -> en_cours, en_attente, oriente, finaux ; en_cours -> transmis, en_attente, oriente, finaux ; en_attente et oriente -> en_cours, l'autre intermédiaire, finaux ; transmis -> finaux ; final -> en_cours (admin, motif). `cas.clos_le` devient la « date d'entrée en statut final ». |
| D-45 | **Attribution d'un cas à un autre pair par un administrateur** (amende D-32) : par défaut le responsable reste le pair référent de la personne ; un administrateur peut confier un cas non final à un autre pair **actif** (formation « mineurs » exigée si la personne est mineure), motif obligatoire (255 car., chiffré), depuis la fiche du cas ou en **attribution groupée** (cases à cocher de la liste, tout ou rien, 50 cas au plus). Historique en ajout seul, notification au pair attribué (numéros de cas seulement). Le pair attribué voit le cas (périmètre = pair responsable) mais **pas la fiche de la personne, ni ses autres cas, ni son identité** (code, genre, tranche d'âge seulement). Un changement de référent de la personne n'emporte plus les cas attribués à un autre pair. | `AttribuerCas`, `attributions_cas`, `CasPolicy::attribuer` (admin + périmètre), `CasAttribue`, `ChangerReferentVictime`. Journal `cas.attribue` : identifiants de pairs, jamais d'identité de personne ni le motif. |
| D-46 | **Cas ou suivi SANS consentement actif autorisé avec justification** (amende D-33) : motif choisi dans le référentiel paramétrable « Motifs sans consentement » + commentaire obligatoire (10 à 1000 car., chiffré). Ajout seul, visible des administrateurs (fiche du cas), **notification aux administrateurs sans identité** (numéro de cas), indicateur « Sans consentement actif » sur la fiche, les suivis et la liste (filtre et indicateur). Un changement de statut reste possible sans consentement. Valable aussi pour une personne mineure (la procédure d'exception de consentement du juriste, PROPOSITION_MINEURS, reste à valider). Pas de dérogation pour une NOUVELLE personne : son consentement est requis à l'enregistrement. | `JustifierSansConsentement`, `derogations_consentement`, `motifs_sans_consentement`, colonnes `cas.sans_consentement` et `suivis_cas.sans_consentement`, `CasSansConsentement`. |
| D-47 | **Clôture d'un cas d'âge « non précisé »** (amende D-34) : un **administrateur** peut terminer le cas (tout statut final) avec un motif obligatoire ; un **pair non** (message : préciser l'âge ou demander à un administrateur). Journal : `age_non_precise`. Cas final = lecture seule pour tous ; réouverture admin avec motif (inchangé). **Pièces jointes : retrait par l'administrateur ou l'auteur de l'ajout (D-37 confirmé).** | `ChangerStatutCas`, `GererPiecesCas`. |

### ADR-039 : statuts, finalité et contraintes
La finalité d'un statut n'est écrite qu'à un endroit (`StatutCas::finalite()`) ; code, listes, pairs (cas « non clos » bloquant l'archivage), relances et lecture seule en dérivent (`estFinal()`, `valeursNonFinales()`). La contrainte CHECK MySQL `cas_cloture_coherente` (clos_le implique clos) est **retirée** car elle figeait la finalité dans la base ; elle est remplacée par `cas_statut_valide` et `suivis_cas_statut_valide` (liste des huit valeurs). Ajouter un statut = enum + machine d'états + migration de la contrainte. L'import legacy est inchangé (aucun statut legacy : en_cours ou ouvert, Q-11).

### ADR-040 : attribution, visibilité et identité
Le périmètre d'un pair reste « cas dont je suis responsable » (`pair_responsable_id`) : attribuer = changer ce champ, historisé dans `attributions_cas`. La fiche de la personne reste réservée à son référent et aux administrateurs (`Victime::visiblePar`) ; la fiche du cas masque l'identité (nom, ville) à un pair qui n'est pas le référent. Cible refusée : non pair, inactif, déjà responsable, non habilité aux mineurs pour un cas de mineur ; cas supprimé ou final refusé.

### ADR-041 : dérogation au consentement
Rejetée : un simple indicateur sans justification. Retenue : table d'ajout seul (motif, commentaire chiffré, auteur, cas et suivi liés) + indicateurs dénormalisés (`sans_consentement`) pour les listes. Le motif est un référentiel administrable comme les autres (désactivation plutôt que suppression, suppression refusée si utilisé).

## 2 nonies. Décisions de la session du 2026-12-11 (phase 6 : chat et notifications)

| Réf. | Décision | Effet |
|---|---|---|
| D-48 | **Chat INTERNE au personnel, jamais avec la victime** (Q-08 tranchée par l'utilisateur). Deux sortes de conversations actives : *interne* (un pair écrit à un administrateur ; un administrateur écrit à un pair ou à un autre administrateur ; jamais pair à pair) et *de cas* (une seule par cas, onglet « Messages » de la fiche, créée au premier message, lisible de quiconque voit le cas : pair responsable, administrateurs ; mineur : habilitation). Les archives importées (`archive_victime`) sont lisibles des administrateurs habilités, en lecture seule, sans jamais de réponse ; chaque ouverture est journalisée. | `ConversationPolicy`, `Conversation::lisiblesPar`, `Messagerie\Index/Fil/Archives`. |
| D-49 | **Les e-mails de notification ne contiennent aucun numéro de cas, aucun code de personne, aucun nom** (critère strict de EX-NTF-02 ; l'application, elle, affiche le numéro de cas). Les e-mails existants (cas attribué, enregistrement sans consentement, consentement retiré) sont resserrés en conséquence. Les rappels et le résumé quotidien ne donnent qu'un NOMBRE. | `CasAttribue`, `CasSansConsentement`, `ConsentementRetire`, `RappelCasSansSuivi`, `ResumeQuotidienCas`. |
| D-50 | **Messages** : chiffrés, texte brut échappé (liens non cliquables), 2 000 caractères, non modifiables ni supprimables (même super administrateur) ; seul l'administrateur peut les **masquer** avec motif chiffré (réversible, journal sans texte ni motif) ; un non-administrateur ne reçoit jamais le contenu masqué. Contrôle d'interface PROPOSITION_MINEURS : un message ou un sujet contenant une adresse e-mail ou un numéro de téléphone (8 chiffres ou plus) est refusé ; numéros de cas et dates restent permis. Limites : 30 messages par minute, 10 conversations par heure et par utilisateur. | `EnvoyerMessage`, `CreerConversationInterne`, `MasquerMessage`, `ContenuMessage`. |
| D-51 | **Le `Gate::before` du super administrateur ne lève jamais le périmètre du chat** : le périmètre est appliqué par la requête (`lisiblesPar`), donc un super administrateur non participant reçoit 404 comme tout le monde. | `Conversation::scopeLisiblesPar`, tests. |
| D-52 | **Notifications** : catalogue dans `config/besypo.php` (12 événements, canaux base / e-mail, défauts, rôles, obligatoire), préférences par utilisateur (table `preferences_notifications`), événements de sécurité non désactivables. Nouveaux événements : cas déclaré (administrateurs, base), cas terminé ou rouvert (pair et administrateurs sauf l'acteur), suivi ajouté par un administrateur (pair), nouveau message (une seule notification par conversation tant que la précédente n'est pas lue), rappel de cas sans suivi, résumé quotidien (e-mail), connexion depuis un nouvel appareil (navigateur/système ou réseau /24 jamais vu, pas à la première connexion). | `PreferencesNotifications`, `AvisCas`, `app/Notifications/*`. |
| D-53 | **Planification compatible cPanel (un seul cron `schedule:run`)** : `besypo:rappeler-cas-sans-suivi` (07:30 ; seuil 30 jours, un rappel par cas et par intervalle de 7 jours, paramètres `RAPPEL_CAS_JOURS` et `RAPPEL_INTERVALLE_JOURS`), `besypo:resume-quotidien` (08:00), `besypo:purger-notifications` (03:15 ; lues 90 jours, non lues 180 jours). Aucune donnée métier ni aucun message n'est purgé (ADR-012). | `routes/console.php`. |
| D-54 | **Actualisation** : sondage Alpine (`resources/js/messagerie.js`) plutôt que `wire:poll`, car `wire:poll` ne garantit pas l'arrêt en onglet masqué : 5 s tant que des messages arrivent, de plus en plus lent (30 s au plus) sinon, ARRÊTÉ quand l'onglet est masqué, repris à l'instant du retour ; cloche à 30 s. Un seul sondage alimente la cloche et la pastille de messages de la barre latérale. | `sondage`, `Cloche`. |
| D-55 | **Reporté** (non décidé par le client ou hors périmètre v1) : pièces jointes de messages (EX-CHT-05, Could), renouvellement annuel de la formation « mineurs » et rappel de consentement (en attente du juriste, D-38), notification temps réel par WebSocket (Reverb : inutile sur mutualisé), pas de conversation de groupe de plus de deux personnes en v1 hors conversation de cas. | Plan. |

### ADR-042 : périmètre du chat et compteurs
Une conversation de cas n'a pas de liste de participants autorisés : l'accès DÉRIVE du cas (`Cas::visiblePar`), donc une attribution (D-45) transfère l'accès au nouveau pair et le retire à l'ancien sans migration de données ; la table des participants ne sert qu'aux accusés de lecture et aux compteurs. Les compteurs de non-lus (barre latérale) sont deux requêtes agrégées (messages, notifications) mémoïsées par requête (`CompteursNavigation`, liaison `scoped`), avec le même périmètre que `lisiblesPar`.

## 2 decies. Décisions de la session du 2026-12-12 (phase 7 : rapports et exports)

| Réf. | Décision | Effet |
|---|---|---|
| D-56 | **Le pair voit les rapports de SES cas** (`rapports.voir` ajouté au rôle pair ; `rapports.exporter` et `exports.exporter` restent S et A) : zone `/pair/rapports`, même écran, périmètre `Cas::visiblePar`. Le pair ne voit pas le pair filtre ni la liste des autres pairs. | `RolesAndPermissionsSeeder`, `Rapports\Index`. |
| D-57 | **Seuil de confidentialité (RG-033)** : pour un non-administrateur, tout effectif de 1 à seuil - 1 est masqué (affiché « < 5 », seuil = `export.seuil_confidentialite`, 5 par défaut, réglable en Paramètres) ; un zéro reste visible ; masquage COMPLÉMENTAIRE : si une seule cellule d'une colonne additive est masquée alors que le total est affiché, le plus petit effectif visible non nul l'est aussi (sinon il se déduit) ; total masqué s'il est lui-même sous le seuil. Le masquage est appliqué dans le service, donc identique à l'écran, en XLSX, CSV et PDF. | `ServiceRapports::finaliser`. |
| D-58 | **Définitions des six rapports** (R-04, à faire valider) : cas comptés à la DATE DES FAITS, victimes à leur date d'enregistrement, suivis à leur date (hors masqués), cas supprimés exclus ; mois toujours avec l'année (le legacy les mélangeait) ; rapport par service : un cas à plusieurs services compte dans chaque ligne, le total compte chaque cas une fois ; rapport par pair : victimes par pair RÉFÉRENT, cas par pair RESPONSABLE actuel ; général : le legacy n'avait pas de période, ici toutes les valeurs en ont une. | `ServiceRapports`, `PariteRapportsLegacyTest`. |
| D-59 | **Cycle de vie d'un export (RG-034)** : confirmation du mot de passe dans la fenêtre SweetAlert2 ET revérification serveur (5 échecs / 15 min), 6 exports / minute / utilisateur, fichier sur le disque privé nommé par un ULID, URL signée valable 5 minutes, USAGE UNIQUE (le chemin est effacé avant l'envoi), réservée à l'auteur, expiration 24 h, purge horaire ; la trace (qui, rapport, format, filtres, lignes) reste dans `exports` et dans le journal, sans le chemin. | `CreerExport`, `ExportController`, `PurgerExports`. |
| D-60 | **Contenu des exports de listes** : cas = numéro, code de la personne, statut, catégorie, violence, services, pair, dates ; personnes = code, genre, tranche d'âge, pays, ville, pair, nombre de cas ; pairs = identité professionnelle, ville, statut, charge. JAMAIS : récit, mesures de protection, signalement, nom, téléphone, e-mail, adresse de la personne. Orientation sexuelle et identité de genre : permission `victimes.exporter_donnees_sensibles` (super administrateur) ET case explicite, vides pour un mineur (D-07). Toute cellule texte commençant par = + - @ est neutralisée. | `SourceListeCas/Victimes/Pairs`, `EcrivainExport::neutraliser`. |
| D-61 | **Pas de bibliothèque tierce côté navigateur** : Chart.js est un paquet npm compilé dans `public/build` (chunk à la demande, 216 Ko non compressés, 74 Ko gzip), chargé seulement quand un graphique devient visible ; le graphique est décoratif, le tableau fait foi (alternative tabulaire, EX-ACC). | `resources/js/rapports.js`. |

### ADR-043 : agrégats SQL et flux
Les rapports ne chargent jamais de modèles : ce sont des agrégats (`count`, `group by`) sur des requêtes de base issues des scopes de périmètre, donc aucun champ chiffré n'est lu ni déchiffré et le coût ne dépend pas du nombre de cas affichés. Les listes exportées sont lues par paquets de 500 (`lazyById`) et écrites en flux (OpenSpout) : mémoire bornée, 50 000 lignes testées. Rejeté : générer en file d'attente (hébergement mutualisé, un export reste court) ; cache des rapports (reporté à la phase 8 selon les mesures).

## 2 undecies. Décisions de la session du 2026-12-13 (phase 8 : tableau de bord KPIs)

| Réf. | Décision | Effet |
|---|---|---|
| D-62 | **Aucun cache des indicateurs, mais des index sur mesure** (le plan prévoyait un cache de 60 s ou une table de synthèse « selon mesures »). Mesures sur 60 000 cas, 30 000 personnes, 150 000 suivis (MySQL local, médiane de 6 exécutions) : administrateur 14 requêtes, **1 044 ms sans index adaptés**, 577 ms avec ; pair très chargé (3 000 cas) 1 187 ms puis **204 ms** (réécriture `whereHas` + index sur la date du suivi) ; sur un volume réaliste (3 000 cas, 7 500 suivis) : administrateur **59 ms**, pair **51 ms**. Un cache de 60 s aurait fait diverger un compteur de sa liste pendant une minute (critère de sortie « compteurs identiques aux listes ») et son invalidation sur écriture est fragile (mises à jour en masse sans événement de modèle). Réévaluer si l'écran administrateur dépasse 1 s sur le volume réel de production (le cache par version bumpée sur écriture serait alors le premier recours, la table de synthèse le second). Bouton « Actualiser » et heure de calcul affichés. | `ServiceTableauDeBord`, migration `2026_12_13_000001`, `scripts/e2e/mesures_tableau_bord.php`. |
| D-63 | **Un compteur = la même requête de périmètre que sa liste.** « Cas à relancer » a une définition unique (`Cas::scopeSansActiviteDepuis`, partagée par la liste, le tableau de bord et la commande de rappel) ; le seuil est `besypo.notifications.rappel_cas_jours` ramené à 30 s'il n'est pas filtrable dans la liste (7, 15, 30, 60). « Cas clos » = statut `clos` (identique à l'onglet), « dont N ce mois-ci » (date d'entrée en statut final) est indicatif. Un test compare chaque compteur au total de la liste ouverte au clic, pour les deux rôles. | `TableauDeBordTest`. |
| D-64 | **Contenu des deux tableaux de bord.** Administrateur : personnes accompagnées, cas ouverts / en cours / clos, cas à relancer, pairs actifs, demandes d'inscription, messages non lus ; alertes (cas à relancer, demandes d'exercice de droit échues ou à moins de 7 jours, administrateurs actifs sans 2FA : nombre pour un administrateur, NOMS pour le super administrateur seulement) ; répartition par statut (les huit statuts, zéros compris) ; graphique « Cas par mois » (12 mois, date des faits comme D-58) avec tableau équivalent repliable. Pair : mêmes indicateurs limités à SES données, suivis du mois, derniers suivis, aucun total global ni graphique comparatif (pas de petits effectifs à masquer). La route `/admin/tableau-de-bord` sert le même composant que `/tableau-de-bord` ; le lien « Administration » du menu, devenu doublon, est retiré. L'alerte « demandes de droit » compte les demandes `recue` ou `en_cours` ; le module de traitement arrive en phase 11, donc pas de lien. Le « Journal » du plan n'existe pas encore : pas de raccourci. | `TableauDeBord`, `Indicateurs`. |
| D-65 | **Recherche globale (EX-DSH-05, Could) livrée.** Bouton et touche « / » (jamais pendant une saisie ni avec une autre fenêtre ouverte), fenêtre `<dialog>` native, focus au champ puis retour au déclencheur, Échap. Familles Cas, Personnes accompagnées, Pairs (administrateur) : chacune limitée au périmètre (`visiblePar`, habilitation « mineurs ») et à la permission du module ; colonnes NON chiffrées seulement (numéro, code, ville, nom EXACT par empreinte, nom/e-mail de pair) ; 5 résultats par famille et lien vers la liste filtrée ; jokers LIKE neutralisés ; 60 recherches par minute et par utilisateur ; aucun terme journalisé. Le masquage rapide ferme toute fenêtre ouverte. | `RechercheGlobale`, `recherche.js`. |
| D-66 | **Masquage des petits effectifs (rapports, D-57) : règle actuelle conservée** (confirmé par l'utilisateur) : le plus petit effectif visible voisin est masqué avec celui qui est sous le seuil. **Le pair garde l'accès à `/pair/rapports`** (ses cas seulement, sans export) : confirmé par l'utilisateur, la matrice ROLES_ET_PERMISSIONS le dit (ligne `rapports`) et un test vérifie permission, absence du bouton d'export et refus de l'action. | D-56, D-57 inchangées. |

### ADR-044 : agrégats du tableau de bord
Le service ne charge que des agrégats (`group by`, `count`) et cinq lignes par liste ; aucune colonne chiffrée n'est lue. Index couvrants choisis par mesure (statut + suppression + clôture ; statut + activité ; date des faits + suppression ; `ouvert_le` ; `date_suivi`) : un index conçu pour une requête a aussi dégradé les autres (optimiseur MySQL), d'où la mesure de bout en bout après chaque ajout. Les « derniers suivis » du pair utilisent une sous-requête corrélée sur la clé primaire (arrêt dès cinq suivis du périmètre) plutôt que `whereIn` (550 ms contre moins de 100 ms). Rejeté : cache (D-62), table de synthèse (coût d'écriture et d'exactitude non justifié par les chiffres).

## 2 duodecies. Décisions de la session du 2026-12-14 (phase 9 : PWA, SEO, performance)

| N° | Décision | Réf. |
|---|---|---|
| D-67 | **Service worker unique, généré par l'application** (`GET /sw.js`, portée `/`) : il embarque la version des assets compilés (empreinte de `public/build/manifest.json`) et la liste de préchargement. Il ne met en cache que `/build/assets/*` (noms hachés) et `/images/ganho/*`, plus la page publique `/hors-ligne` ; **aucune page n'est jamais mise en cache** (les navigations passent par le réseau, repli sur `/hors-ligne`), aucune réponse `text/html` n'est stockée, les requêtes non GET et tierces ne sont pas interceptées. Les anciens caches sont supprimés à l'activation. | EX-PWA-02 ; `resources/views/sw.blade.php`, `ServiceWorkerController`. |
| D-68 | **Vidage à la déconnexion** : à la soumission du formulaire de déconnexion (`data-logout`), la page envoie `purge` au service worker, qui supprime TOUS les caches `besypo-*` puis reconstitue la seule coquille publique (page hors connexion, CSS, polices, logo, chargée sans identifiants). Sans service worker actif, la page supprime elle-même les caches. Vérifié en Chrome réel avec une entrée témoin. | EX-PWA-04 ; `resources/js/pwa.js`. |
| D-69 | **Page `/hors-ligne`** publique, noindex, sans session ni donnée personnelle ; message explicite : les dossiers ne sont jamais conservés sur l'appareil. Aucune donnée privée n'est donc disponible hors connexion (choix de sécurité : pas de mode hors ligne des dossiers). | EX-PWA-02. |
| D-70 | **Invitation d'installation discrète** (composant `x-ui.installer`, conservé par `@persist`) : apparaît 20 s après l'événement `beforeinstallprompt` (ou à l'arrivée sur iOS Safari avec consigne « Partager > Sur l'écran d'accueil »), jamais pendant une saisie, une fenêtre ouverte, le bandeau de consentement ou l'écran verrouillé, jamais sur les écrans de connexion ni l'écran neutre ; « Plus tard » la repousse de 14 jours (`localStorage`, indisponibilité tolérée) ; masquée si l'application est déjà installée. | EX-PWA-03. |
| D-71 | **Manifeste** : ajout de `id`, `scope`, `description`, `dir`, `orientation`, `categories`, `prefer_related_applications:false` ; icônes PNG 192, 512 et maskable 512 (taille réelle contrôlée par test) ; `start_url:"/"`. Servi en `application/manifest+json` (`.htaccess`). | EX-PWA-01. |
| D-72 | **`<head>` SEO centralisé** (`x-seo.meta`) : une seule initialisation par page, titre unique, description, canonical ABSOLU construit sur `APP_URL` (jamais sur l'en-tête Host, sans double barre oblique), Open Graph (image 1200x630, `og:locale=fr_FR`), Twitter `summary_large_image`, JSON-LD. **Ces balises ne sont émises que pour les pages indexables** ; toute autre page n'a que `robots noindex, nofollow`. Aucun `keywords`. | EX-SEO-04, 09. |
| D-73 | **Source unique des pages indexables** (`App\Support\Seo\PagesPubliques`) : le sitemap, l'en-tête `X-Robots-Tag` et la balise `robots` en dérivent ; `robots.txt` liste les préfixes privés et un test vérifie que TOUTE route GET non publique est couverte par un `Disallow`. Une seule page est indexable aujourd'hui : l'accueil. | EX-SEO-01..03. |
| D-74 | **Écart assumé EX-SEO-05 / EX-SEO-01** : le plan demande un JSON-LD `Organization` sur la page de connexion, mais les pages d'authentification sont `noindex` (EX-SEO-01) : le JSON-LD `Organization` est donc sur l'accueil (indexable) et le composant sait produire un `BreadcrumbList` (testé) pour les futures pages légales, qui n'existent pas encore (textes juridiques attendus du client). | À valider. |
| D-75 | **Compression et cache** : `public/.htaccess` active Brotli / gzip (`mod_filter` requis, blocs ignorés sans erreur si un module manque, vérifié sur Apache 2.4.54), cache IMMUABLE uniquement pour `/build/assets/` (noms hachés, réponses 200 seulement), 30 jours pour `/images/`, 1 jour pour `favicon.ico` et le manifeste. Le `immutable` précédent sur les images non hachées a été retiré (une image modifiée sous le même nom serait restée en cache un an). Filet applicatif `CompresserReponse` (gzip, Brotli si l'extension existe) pour un hébergement sans `mod_deflate`, désactivable (`COMPRESSION_APPLICATIVE=false`). | EX-PER-10 ; ADR-045. |
| D-76 | **Budgets de poids testés** (Pest) : JS initial (entrée + Livewire/Alpine CSP) <= 120 Ko gzip, CSS <= 40 Ko gzip, deux sous-ensembles de police, Chart.js et SweetAlert2 en import dynamique, aucune URL tierce dans le HTML des pages publiques ni dans le CSS compilé. | EX-PER-07, 12. |
| D-77 | **Lighthouse** : `lighthouserc.json` (lhci, pour un CI Linux) et `scripts/lighthouse/mesurer.py` (CLI Lighthouse, médiane de N exécutions, session par cookie pour les écrans connectés). `lhci autorun` s'est bloqué sous Windows (processus Chrome résiduel qui garde les tubes ouverts) : la mesure locale passe par `mesurer.py`. Seuil « Bonnes pratiques » ramené à 80 : le seul audit en échec (`deprecations`, score 81 partout) vient d'Alpine embarqué par Livewire 4 (« Fenced Frame API is deprecated »), pas de notre code. | EX-PER-02 ; à valider. |

### ADR-045 : PWA sans donnée privée sur l'appareil
Le service worker est volontairement « pauvre » : il accélère les fichiers publics versionnés et offre une page de repli, mais il ne sert jamais de contenu applicatif. Une PWA qui mettrait en cache des pages de dossiers exposerait des données de victimes sur un appareil de terrain perdu ou saisi, contredisant le chiffrement, le verrouillage et le masquage rapide. Le vidage à la déconnexion est donc une défense en profondeur (il n'y a rien de privé à vider), et un test navigateur vérifie qu'aucune URL privée n'entre jamais dans un cache. Les SW dynamiques (génération par route) évitent un fichier statique à tenir à jour à chaque build.

## 2 terdecies. Validations de l'utilisateur (2026-12-15, passage qualité avant publication)

| N° | Validation | Réf. |
|---|---|---|
| V-01 | **D-74 validé** : le JSON-LD `Organization` reste sur l'accueil seulement (les pages d'authentification sont `noindex`). | EX-SEO-05 |
| V-02 | **D-77 validé** : seuil Lighthouse « Bonnes pratiques » = 80 (audit `deprecations` dû à Alpine embarqué par Livewire 4). **À revérifier à chaque mise à jour de Livewire ou d'Alpine** ; relever le seuil dès que l'audit passe. | `scripts/lighthouse/mesurer.py` |
| V-03 | **D-62 à D-66 validés** : tableaux de bord à 8 indicateurs (administrateur) et 6 (pair), lien « Administration » supprimé du menu, aucun cache des rapports ni des indicateurs. **À réévaluer si l'écran administrateur dépasse 1 s en production** (cache de 60 s ou table de synthèse, voir ADR-044). | Phase 8 |
| V-04 | **Administrateurs sans 2FA** : les noms ne sont visibles que du super administrateur ; les autres rôles voient un effectif, avec le seuil « < 5 » pour les non-administrateurs. | Phase 8 |

## 3. Documents mis à jour le 2026-12-07
`docs/instructions/` alignés sur BASE_DE_DONNEES (ULID, statuts de cas, rôles), suppression du mode sombre, API Livewire 4, politique de session, chat interne, rétention. Voir les bandeaux « Mise à jour 2026-12-07 » en tête de chaque fichier modifié.
