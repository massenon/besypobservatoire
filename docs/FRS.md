# FRS : Functional Requirements Specification

Projet **besypo-laravel**. Version 1.0, 7 décembre 2026. Spécifie module par module, écran par écran, onglet par onglet. Les règles (`RG-`) sont dans [BRS.md](BRS.md), les exigences (`EX-`) dans [SRS.md](SRS.md), les champs en base dans [BASE_DE_DONNEES.md](BASE_DE_DONNEES.md). Matrice détaillée des droits : `ROLES_ET_PERMISSIONS.md`. Gabarits, toasts, design : `LAYOUT.md`, `TOAST.md`, `UI_UX_DESIGN_SYSTEM.md`.

## Sommaire
0. [Conventions transverses](#0-conventions-transverses)
1. [Authentification et compte](#1-authentification-et-compte)
2. [Référentiels](#2-référentiels)
3. [Pairs](#3-pairs)
4. [Victimes](#4-victimes)
5. [Cas](#5-cas)
6. [Suivi de cas (fiche cas, onglets)](#6-fiche-cas-et-suivi)
7. [Messagerie (chat)](#7-messagerie-chat)
8. [Notifications](#8-notifications)
9. [Rapports et exports](#9-rapports-et-exports)
10. [Tableau de bord KPIs](#10-tableau-de-bord-kpis)
11. [Paramètres système](#11-paramètres-système)
12. [Journal d'activité et d'accès](#12-journal-dactivité-et-daccès)
13. [Droits des personnes et conformité](#13-droits-des-personnes-et-conformité)
14. [PWA et pages publiques](#14-pwa-et-pages-publiques)
15. [Catalogue des messages](#15-catalogue-des-messages)
16. [Traçabilité](#16-traçabilité)

---

## 0. Conventions transverses

### 0.1 Identifiants d'écran
`SCR-<module>-<nn>`. Chaque écran précise : route, rôle, objectif, composants, champs, actions, états, règles, messages, exigences.

### 0.2 Gabarits d'écran
- **Liste** (Livewire table) : barre de recherche (délai 300 ms), filtres, tri par colonne (`aria-sort`), pagination serveur (25 par page, choix 10/25/50), compteur de résultats annoncé (`aria-live`), état vide illustré avec action principale, état de chargement (squelette), `<caption class="sr-only">`, colonnes `scope="col"`, actions de ligne via menu Alpine, pas de `<h2>` par ligne (FSE-A10).
- **Formulaire** : labels visibles au-dessus des champs 48 px, `id`/`for`, `autocomplete` adaptés, erreur sous le champ (`aria-describedby`, `role="alert"` sur le résumé), boutons pilule 48 px (primaire à droite, annuler à gauche), validation en direct (`wire:model.blur`), désactivation anti double-soumission (`wire:loading.attr="disabled"`).
- **Fiche** : en-tête (titre, statut, actions), onglets accessibles (`role="tablist"`, flèches clavier), l'onglet actif est dans l'URL (`?onglet=suivi`) et le chargement des onglets est différé (`lazy`).
- **Confirmation destructrice** : SweetAlert2 avec rappel de l'objet, bouton rouge, motif obligatoire si RG-025.
- Tous les écrans sont en français, `lang="fr"`, zoom autorisé, focus visible.

### 0.3 États génériques d'un enregistrement
`actif` / `désactivé` (référentiels) ; `en_attente` / `actif` / `suspendu` / `archive` (comptes) ; `ouvert` / `en_cours` / `transmis` / `clos` (cas) ; suppression logique (visible admin dans une vue « Corbeille »).

### 0.4 Erreurs HTTP
403 « Accès refusé », 404 « Page introuvable » (également pour un objet hors périmètre), 419 « Session expirée, rechargez la page », 429 « Trop de tentatives, réessayez dans N secondes », 500 « Une erreur est survenue » (sans détail technique, référence d'incident), 503 « Maintenance ». Vues dédiées, `noindex`.

---

## 1. Authentification et compte

Exigences : EX-AUT-01 à 06. Règles : RG-001 à RG-008.

### SCR-AUT-01 Connexion (`/connexion`, public)
- Champs : e-mail (type email, `autocomplete="username"`), mot de passe (`current-password`, afficher/masquer), « Se souvenir de moi » (décoché par défaut ; pair 30 jours, admin 24 h avec 2FA toujours exigée).
- Actions : Se connecter ; lien « Mot de passe oublié » ; lien « Demander un accès » ; lien vers le site vitrine.
- États : normal, chargement, erreur d'identifiants, compte `en_attente`/`suspendu` (message neutre « Compte indisponible, contactez votre administrateur »), limitation (429), 2FA requise.
- Règles : message d'erreur identique pour compte inconnu et mauvais mot de passe ; régénération de session ; compteur d'échecs (5) ; redirection vers l'URL prévue si interne (EX-SEC-08), sinon tableau de bord selon le rôle.
- Anciennes URL (`/index`, `/admin`, `/pair`) : redirection 301 vers cette page.

### SCR-AUT-02 Défi 2FA (`/connexion/2fa`)
Champ code à 6 chiffres (`autocomplete="one-time-code"`), bascule « code de récupération ». Erreur : « Code invalide ou expiré ». Limitation de débit.

### SCR-AUT-03 Activation 2FA (`/app/profil/securite`, forcée pour admin)
Onglet Sécurité du profil : QR code, clé manuelle, confirmation par un code, affichage unique de 8 codes de récupération avec bouton « Copier » et « Télécharger ». Désactivation (pair) uniquement après confirmation du mot de passe.

### SCR-AUT-04 Mot de passe oublié (`/mot-de-passe-oublie`)
Champ e-mail. Réponse unique : « Si cette adresse correspond à un compte, un e-mail vient d'être envoyé. » Aucune redirection vers le jeton (SEC-C2).

### SCR-AUT-05 Réinitialisation (`/mot-de-passe/reinitialiser/{jeton}`)
Champs : nouveau mot de passe, confirmation (jauge de force). Erreurs : « Lien expiré ou déjà utilisé » ; règles de mot de passe affichées. Après succès : toutes les autres sessions sont invalidées, notification e-mail « Votre mot de passe a été modifié ».

### SCR-AUT-06 Demande d'accès pair (`/demande-acces`, public)
Champs : prénom, nom, e-mail, téléphone, ville, organisation/référent, message, honeypot, case d'engagement de confidentialité (non pré-cochée). Résultat : « Votre demande a été transmise ; vous serez contacté après étude. » Crée un compte `en_attente` sans mot de passe utilisable. Limitation : 3 demandes/heure/IP.

### SCR-AUT-07 Première connexion / invitation (`/invitation/{jeton}`)
Étapes : 1) définir le mot de passe ; 2) lire et accepter l'engagement de confidentialité (date et version stockées) ; 3) activer la 2FA (obligatoire admin). Jeton à usage unique, expiration 72 h.

### SCR-AUT-08 Profil (`/app/profil`, tous rôles authentifiés), onglets
| Onglet | Contenu | Règles |
|---|---|---|
| Informations | Prénom, nom, téléphone, ville, pays, langue, photo (facultative) | E-mail non modifiable par l'utilisateur (demande à l'admin) |
| Sécurité | Changement de mot de passe (ancien requis), 2FA, sessions actives avec « Déconnecter les autres » | RG-006, RG-007 |
| Notifications | Canaux et événements (EX-NTF-03) | — |
| Activité | 20 dernières actions de l'utilisateur | lecture seule |

### Déconnexion
Bouton dans le menu utilisateur (POST) ; invalide la session, supprime les caches PWA privés (EX-PWA-04), met à jour `last_seen_at`. Inactivité : avertissement 60 s avant expiration (dialogue), puis déconnexion.

---

## 2. Référentiels

Zone : `/admin/referentiels` (admin). Exigences EX-REF-01 à 04. Trois modules identiques par structure : **Catégories de cas**, **Types de violence**, **Types de service**. Page mère avec trois onglets.

### SCR-REF-01 Liste (un onglet par référentiel)
Colonnes : libellé, description (tronquée), nombre de cas liés, statut (actif/désactivé), ordre, actions (modifier, désactiver/activer, supprimer si 0 lien). Recherche, filtre de statut. Bouton « Ajouter ».

### SCR-REF-02 Formulaire (dialogue `<dialog>`)
Champs : libellé (obligatoire, ≤ 120, unique, insensible à la casse), description (≤ 500), couleur/icône optionnelles, actif (défaut oui). Slug généré (non modifiable après création).
Erreurs : « Ce libellé existe déjà » ; « Le libellé est obligatoire ».
Suppression : seulement sans cas lié, sinon message « Utilisé par N cas : désactivez-le plutôt ». Réordonnancement par glisser-déposer accessible (boutons monter/descendre).
Journal : création, modification, activation/désactivation, suppression.

---

## 3. Pairs

Zone : `/admin/pairs`. Exigences EX-PAI-01 à 05. Règles RG-001, RG-002, RG-012, RG-013.

### SCR-PAI-01 Liste des pairs
Colonnes : nom, e-mail, ville, statut, nb victimes, nb cas ouverts, dernière activité (`last_seen_at`), actions. Filtres : statut, ville, 2FA activée. Onglets de tête : **Actifs**, **En attente** (badge compteur), **Suspendus**, **Archivés**. Actions de masse : réaffecter, suspendre (confirmation).

### SCR-PAI-02 Création / invitation
Champs : prénom, nom, e-mail, téléphone, sexe (liste), ville, pays, adresse (facultative), photo (facultative). À l'enregistrement : e-mail d'invitation, statut `en_attente` jusqu'à acceptation. Erreurs : « Cette adresse e-mail est déjà utilisée » ; « Ce numéro est déjà utilisé ».

### SCR-PAI-03 Fiche pair (onglets)
| Onglet | Contenu |
|---|---|
| Profil | Identité, coordonnées, statut, 2FA, dernière connexion ; actions : modifier, suspendre/réactiver, archiver, renvoyer l'invitation, réinitialiser la 2FA |
| Victimes | Table des victimes dont il est référent (codes anonymes) |
| Cas | Table des cas dont il est responsable, filtre statut |
| Activité | Journal filtré sur cet utilisateur |

### SCR-PAI-04 Approbation d'une demande
Dans l'onglet « En attente » : voir la demande, Approuver (envoi d'invitation), Refuser (motif, e-mail neutre optionnel). Journalisé.

### SCR-PAI-05 Réaffectation
Dialogue : choisir le pair cible parmi les actifs ; liste des éléments transférés (nb victimes, nb cas) ; confirmation Swal. Action atomique. Archivage refusé s'il reste des cas non clos : « Ce pair est responsable de N cas non clos : réaffectez-les d'abord. »

Statuts de compte (RG-002) : `en_attente` → `actif` (approbation + invitation acceptée) → `suspendu` ↔ `actif` ; `actif`/`suspendu` → `archive` ; `archive` → `actif` (admin). Aucune suppression physique.

---

## 4. Victimes

Zones : `/pair/victimes` (pair) et `/admin/victimes` (admin). Exigences EX-VIC-01 à 08. Règles RG-004, RG-012, RG-014 à RG-016, RG-024 à RG-026.

### SCR-VIC-01 Liste
- Pair : mes victimes. Admin : toutes ; filtre « pair référent ».
- Colonnes : code `VIC-…`, nom (affiché selon permission), genre, ville, pair référent (admin), nb cas, dernier suivi, statut du dossier, actions.
- Recherche : par code, par nom (comparaison sur nom chiffré via empreinte exacte : saisie complète), par ville.
- États : vide « Aucune victime enregistrée » avec bouton « Enregistrer une victime ».
- Export (permission) : voir §9.

### SCR-VIC-02 Création / édition (formulaire à étapes Alpine)
| Étape | Champs | Validation |
|---|---|---|
| 1. Identité | prénom, nom, genre (Masculin, Féminin, Autre/Non précisé), date de naissance, situation matrimoniale (Célibataire, Marié(e), Divorcé(e), Veuf(ve), Union libre, Non précisé), profession | Prénom/nom obligatoires ≤ 100 ; date de naissance passée ; âge < 15 ans = avertissement (Q-07) |
| 2. Contact et localisation | téléphone (indicatif Bénin par défaut), e-mail facultatif, pays, ville, département/région, adresse (facultative, avec rappel de minimisation) | Format téléphone E.164 ; e-mail RFC |
| 3. Consentement | Texte versionné affiché ; case « La personne a donné son consentement explicite au traitement de ses informations » (non cochée) ; moyen de recueil (oral, écrit, autre) ; case facultative « consentement au partage avec un autre pair/admin » | **Obligatoire** (RG-015) ; erreur : « Le consentement est obligatoire pour enregistrer cette personne » |
| 4. Pièces | Photo (facultative, désactivable en paramètre), documents | RG-026 |
| 5. Récapitulatif | Relecture avant envoi | — |

Doublon potentiel : avertissement non bloquant « Une victime avec le même téléphone/e-mail existe déjà » ; lien vers la fiche si dans le périmètre, sinon message neutre invitant à contacter un admin.
Enregistrement : code anonyme généré, référent = le pair connecté (admin choisit le référent), consentement créé, journal.

### SCR-VIC-03 Fiche victime (onglets)
| Onglet | Contenu | Remarques |
|---|---|---|
| Résumé | Identité (selon permission), contact, localisation, référent, dates, indicateurs | Journal d'accès à l'ouverture (RG-040) |
| Cas | Table des cas de la victime, bouton « Déclarer un cas » | Pré-remplit la victime |
| Consentements | Historique des consentements (date, version, auteur, moyen), retrait de consentement (admin ou référent) | Un retrait déclenche un message à l'admin (droits) |
| Pièces jointes | Photo et documents, téléchargement autorisé, ajout/retrait | RG-026 |
| Historique | Journal filtré (admin) ou chronologie simplifiée (pair) | — |

Actions : modifier, changer de référent (admin), supprimer logiquement avec motif (admin), restaurer (admin, Corbeille). Un pair ne peut pas supprimer (RG-025).

---

## 5. Cas

Zones : `/pair/cas`, `/admin/cas`. Exigences EX-CAS-01 à 08. Règles RG-020 à RG-025.

### SCR-CAS-01 Liste des cas
Colonnes : numéro `CAS-…`, date des faits, victime (code), catégorie, type de violence, services, statut (badge texte + icône, AA), responsable (admin), dernier suivi, actions. Filtres : statut, catégorie, violence, service, pair (admin), période, « sans suivi depuis N jours ». Onglets de tête : Tous, Ouverts, En cours, Transmis, Clos (+ Corbeille pour admin). Tri par défaut : activité récente.

### SCR-CAS-02 Déclaration d'un cas (assistant, `/pair/cas/nouveau`)
| Étape | Contenu | Règles |
|---|---|---|
| 1. Victime | Choix : « Victime existante » (recherche parmi ses victimes) ou « Nouvelle victime » (sous-formulaire SCR-VIC-02 en ligne) | Atomicité (RG-024) |
| 2. Faits | Date (≤ aujourd'hui), heure (facultative), lieu (ville, facultatif), catégorie, type de violence | Référentiels actifs seulement |
| 3. Services | Cases à cocher : Informations utiles, Écoute et conseils, Consultations (au moins une) | RG-011, RG-021 |
| 4. Récit | Zone de texte (≤ 5 000 car., compteur), rappel « Évitez les informations non nécessaires » | Texte chiffré ; jamais HTML |
| 5. Récapitulatif | Relecture, consentement rappelé | — |
Brouillon automatique local (navigateur, sans donnée de récit : seulement les listes choisies) ; en cas d'erreur serveur, le formulaire est conservé. À l'envoi : numéro généré, confirmation Swal « Cas CAS-… créé », redirection vers la fiche.

---

## 6. Fiche cas et suivi

### SCR-CAS-03 Fiche cas (`/pair/cas/{ulid}`, `/admin/cas/{ulid}`), onglets
| Onglet | Contenu | Actions |
|---|---|---|
| Résumé | Numéro, statut, responsable, victime (lien), catégorie, violence, services, date/heure des faits, récit (affichage à la demande : bouton « Afficher le récit » qui journalise l'accès) | Modifier (pair responsable ou admin), changer le statut, supprimer logiquement (admin), rouvrir (admin) |
| Suivi | Chronologie des suivis (plus récent d'abord) : date, auteur, qualification, action, suivi ; bouton « Ajouter un suivi » | Ajout ; suivi rectificatif ; masquage (admin, motif) |
| Victime | Résumé de la victime dans la limite de la permission | Lien vers la fiche |
| Pièces jointes | Documents du cas | Ajout/retrait selon rôle |
| Messages | Conversation liée au cas (voir §7) | Écrire |
| Historique | Changements de statut et modifications (activitylog) | Lecture seule |

### SCR-CAS-04 Ajout d'un suivi (dialogue)
Champs : date (défaut maintenant), qualification (liste : référentiel court paramétrable, ou texte libre ≤ 255), action menée (texte ≤ 2 000), suivi/observations (texte ≤ 2 000), nouveau statut (facultatif, transitions permises uniquement). Au moins l'un des champs action/suivi est obligatoire. Erreur : « Saisissez au moins l'action menée ou le suivi ».

### Cycle de vie du statut (RG-022)
```
ouvert -> en_cours -> transmis
ouvert -> clos      en_cours -> clos     transmis -> clos
clos -> en_cours (réouverture, admin uniquement, motif)
```
Messages : « Transition non autorisée depuis le statut “clos” » ; « La réouverture est réservée aux administrateurs ». Changement de statut : Swal de confirmation avec motif pour `clos` et réouverture.

---

## 7. Messagerie (chat)

Zone : `/app/messages`. Exigences EX-CHT-01 à 05. Règles RG-030, RG-031. Périmètre sous réserve de Q-08.

### SCR-CHT-01 Liste des conversations (barre latérale de la page)
Conversations triées par dernier message ; badge de non-lus ; recherche par interlocuteur ; bouton « Nouvelle conversation » (pair → admin ; admin → pair). Liens vers le cas associé.

### SCR-CHT-02 Fil de discussion
Bulles, horodatage, état de lecture ; zone de saisie (≤ 2 000 car., Entrée envoie, Maj+Entrée saut de ligne) ; `wire:poll` 5 s en onglet visible, suspendu en onglet masqué ; texte brut, liens non cliquables par défaut ; pas de suppression par l'utilisateur ; l'admin peut masquer un message avec motif. État vide : « Aucun message. Écrivez le premier. » Erreur d'envoi : conservation du texte et bouton « Réessayer ».

---

## 8. Notifications

Exigences EX-NTF-01 à 04 ; détail dans `NOTIFICATIONS_SYSTEM.md`.

### SCR-NTF-01 Cloche et liste (`/app/notifications`)
Compteur, liste paginée, filtre non lues, « Tout marquer comme lu ». Événements : nouvelle affectation (victime/cas), nouveau message, demande d'accès (admin), rappel de cas sans suivi, demande de droit (admin), alerte de sécurité (connexion depuis un nouvel appareil). Contenu in-app : texte générique + lien ; **aucune donnée de victime dans l'e-mail** (RG-032).

---

## 9. Rapports et exports

Zone : `/admin/rapports` (admin) ; `/pair/rapports` (périmètre pair). Exigences EX-RAP-01 à 08. Règle RG-033, RG-034.

### SCR-RAP-01 Page Rapports (onglets)
| Onglet | Contenu (équivalent legacy) | Filtres |
|---|---|---|
| Général | Totaux victimes, cas, suivis, pairs sur la période (`rapport_general`) | année, mois, plage de dates |
| Mois et sexe | Victimes/cas par mois (avec année) et par sexe (`rapport`) | année, plage |
| Par pair | Victimes et cas par pair (`rapport_pair`) | période, pair |
| Types de violence | Répartition (`rapport_type_violence`) | période, catégorie |
| Catégories | Répartition (`rapport_category`) | période, violence |
| Types de service | Répartition (`rapport_type_service`) | période |

Chaque onglet : tableau (avec légende), graphique (Chart.js en chargement différé, alternative tabulaire), totaux, bouton « Exporter ». Les chiffres sont calculés sur les cas non supprimés ; une note affiche la période et la date de calcul. Cellules d'effectif < seuil masquées « < 5 » pour un non-admin (RG-033).

### SCR-RAP-02 Export
Dialogue : format (XLSX, CSV, PDF), périmètre rappelé, confirmation du mot de passe. Fichier généré côté serveur, téléchargé via URL signée à courte durée, supprimé ensuite. Journal d'export : qui, rapport, filtres, nombre de lignes, format. Exports de listes (victimes, cas, pairs) : colonnes limitées au nécessaire, jamais le récit ni les champs chiffrés sensibles sauf permission `export.donnees-sensibles` (admin). Erreur : « L'export a échoué, réessayez ou contactez l'administrateur » ; limite 6 exports/minute.

---

## 10. Tableau de bord KPIs

Exigences EX-DSH-01 à 05.

### SCR-DSH-01 Tableau de bord admin (`/admin`)
Bloc d'accueil (« Bonjour {prénom} »), 6 KPIs cliquables (victimes, cas ouverts, cas en cours, cas clos ce mois, pairs actifs, demandes en attente), graphique « Cas par mois », répartition par statut, derniers cas, cas sans suivi depuis 30 jours, messages non lus, alertes (demandes de droit à échéance, admin sans 2FA). Actions rapides en boutons pilule : Nouveau pair, Rapports, Journal.

### SCR-DSH-02 Tableau de bord pair (`/pair`)
KPIs : mes victimes, mes cas ouverts/en cours, suivis ce mois ; liste « Mes cas à relancer » ; derniers suivis ; bouton principal « Déclarer un cas ».

Règles : compteurs identiques aux listes (mêmes requêtes de portée), **sans cache** (D-62 : mesures, index sur mesure, bouton « Actualiser » et heure de calcul), chargement différé des graphiques avec tableau équivalent, états vides explicites. Les deux tableaux de bord sont servis par la même route `/tableau-de-bord` (et `/admin/tableau-de-bord`) selon le rôle ; le contenu retenu est décrit en D-64. SCR-DSH-03 (EX-DSH-05, Could) : recherche globale, touche « / » (D-65).

---

## 11. Paramètres système

Zone : `/admin/parametres` (admin). Exigences EX-PAR-01 à 04.

| Onglet | Champs | Règles |
|---|---|---|
| Organisation | Nom, nom du site, URL, e-mail de contact, téléphone, adresse, ville, pays, logo, favicon | Logo : PNG/SVG/WebP ≤ 1 Mo, public (seule exception : logo) |
| Sécurité | Durée d'inactivité (admin/pair), 2FA obligatoire pour pairs (oui/non), tentatives max, seuil de confidentialité des rapports, photos de victimes autorisées (oui/non) | Valeurs bornées ; journalisé |
| Conformité | Texte de consentement (versionné), durées de rétention, mentions légales (éditeur, hébergeur, DPO), contact droits | Nouvelle version = nouvel enregistrement, anciens consentements inchangés |
| E-mail | Expéditeur, nom d'affichage, test d'envoi | Identifiants SMTP dans `.env` uniquement, jamais affichés |
| Maintenance | Mode maintenance, version, état des sauvegardes, état des files | Lecture seule + action « Activer la maintenance » |

Chaque enregistrement : toast de succès, journal, invalidation du cache de paramètres.

---

## 12. Journal d'activité et d'accès

Zone : `/admin/journal`. Exigences EX-JRN-01 à 04.

### SCR-JRN-01 Journal (onglets)
| Onglet | Contenu |
|---|---|
| Activité | Créations, modifications, suppressions, changements de statut, connexions, exports : date, auteur, action, objet, IP, détail (différences sans valeur sensible) |
| Accès | Consultations de fiches victime/cas, affichages de récit, téléchargements : date, auteur, objet, IP |
| Sécurité | Échecs de connexion, verrouillages, 2FA, changements de mot de passe, tentatives d'accès refusées (403/404 de périmètre) |
| Exports | Exports produits |
Filtres : auteur, type d'objet, action, période ; recherche par code victime/cas ; pagination serveur ; export CSV réservé (journalisé). Le journal n'est ni éditable ni supprimable (purge par rétention seulement).

---

## 13. Droits des personnes et conformité

Zone : `/admin/droits`. Exigences EX-CNF-01 à 04. Règle RG-042.

### SCR-CNF-01 Liste des demandes
Colonnes : référence, type (accès, rectification, effacement, opposition), date de réception, échéance (J+30, badge de retard), statut (reçue, en cours, traitée, refusée), responsable. Filtres.

### SCR-CNF-02 Fiche d'une demande
Onglets : **Demande** (origine, pièce d'identité vérifiée oui/non sans stockage du document par défaut), **Dossier concerné** (recherche de la victime par code ou empreinte), **Traitement** (actions : exporter les données, rectifier, anonymiser, refuser avec motif), **Preuve** (courrier de réponse, date). L'anonymisation exige la confirmation du mot de passe et est irréversible.

### SCR-CNF-03 Consentements et rétention
Vue des dossiers arrivant à échéance (clos depuis N ans) avec prévisualisation de la commande `besypo:retention --dry-run`.

---

## 14. PWA et pages publiques

Exigences EX-PWA-01 à 04, FSE-S1 à S10.

| Écran | Route | Contenu |
|---|---|---|
| SCR-PWA-01 Hors-ligne | `/hors-ligne` | Message clair, bouton « Réessayer », aucune donnée de victime |
| SCR-PWA-02 Invitation d'installation | composant global | Apparaît après 25 s sur écrans connectés si installable, jamais pendant une saisie, repoussée 14 jours après fermeture |
| SCR-PUB-01 Mentions légales | `/mentions-legales` | Éditeur, hébergeur, contact (indexable) |
| SCR-PUB-02 Confidentialité | `/confidentialite` | Finalités, base légale, durées, droits, contact (indexable) |
| SCR-PUB-03 Cookies | `/cookies` | Cookies essentiels uniquement, pas de traceur |
| SCR-PUB-04 Pages d'erreur | 403, 404, 419, 429, 500, 503 | Titres distincts (FSE-A8), bouton retour |
| SCR-PUB-05 `robots.txt`, `sitemap.xml`, `manifest.webmanifest` | racine | Sitemap : pages publiques uniquement ; robots : Disallow des zones privées |

Toutes les pages privées émettent `<meta name="robots" content="noindex,nofollow">` et `X-Robots-Tag: noindex, nofollow` ; le service worker met en cache uniquement les assets versionnés (voir NFRS).

---

## 15. Catalogue des messages

Les messages sont dans `lang/fr/*.php`, ton sobre, tutoiement exclu (vouvoiement), sans jargon ni détail technique.

| Code | Contexte | Message |
|---|---|---|
| MSG-AUT-01 | Identifiants invalides | Identifiants incorrects. |
| MSG-AUT-02 | Compte indisponible | Ce compte est indisponible. Contactez votre administrateur. |
| MSG-AUT-03 | Verrouillage | Trop de tentatives. Réessayez dans {secondes} secondes. |
| MSG-AUT-04 | Reset demandé | Si cette adresse correspond à un compte, un e-mail vient d'être envoyé. |
| MSG-AUT-05 | Jeton invalide | Ce lien est expiré ou a déjà été utilisé. |
| MSG-AUT-06 | Session expirée | Votre session a expiré. Reconnectez-vous. |
| MSG-VAL-01 | Champ obligatoire | Ce champ est obligatoire. |
| MSG-VAL-02 | Doublon | Cette valeur existe déjà. |
| MSG-VIC-01 | Consentement manquant | Le consentement est obligatoire pour enregistrer cette personne. |
| MSG-VIC-02 | Doublon potentiel | Une fiche semble déjà exister pour ce contact. |
| MSG-CAS-01 | Création | Le cas {numero} a été créé. |
| MSG-CAS-02 | Transition refusée | Ce changement de statut n'est pas autorisé. |
| MSG-CAS-03 | Suivi vide | Saisissez au moins l'action menée ou le suivi. |
| MSG-REF-01 | Suppression refusée | Cet élément est utilisé par {n} cas. Désactivez-le plutôt. |
| MSG-PAI-01 | Archivage refusé | Ce pair est responsable de {n} cas non clos. Réaffectez-les d'abord. |
| MSG-FIC-01 | Fichier refusé | Ce fichier n'est pas accepté (formats : JPEG, PNG, WebP, PDF ; 5 Mo maximum). |
| MSG-SEC-01 | Accès refusé | Vous n'avez pas accès à cette page. |
| MSG-SEC-02 | Confirmer le mot de passe | Confirmez votre mot de passe pour continuer. |
| MSG-RAP-01 | Export échoué | L'export a échoué. Réessayez ou contactez l'administrateur. |
| MSG-GEN-01 | Succès | Les modifications ont été enregistrées. |
| MSG-GEN-02 | Erreur serveur | Une erreur est survenue. Référence : {code}. |

## 16. Traçabilité

| Module FRS | Exigences | RG | Audit |
|---|---|---|---|
| §1 Authentification | EX-AUT-01..06 | RG-001..003, 006..008 | SEC-C2, C3, E3, M7 ; ARC-S2..S4, S8 ; FSE-A3, A4 |
| §2 Référentiels | EX-REF-01..04 | RG-010, 011 | ARC §3.2 |
| §3 Pairs | EX-PAI-01..05 | RG-002, 012, 013 | SEC-M7, ARC-S4 |
| §4 Victimes | EX-VIC-01..08 | RG-004, 014..016, 025, 026 | SEC-C4, E4, E5, M5 ; ARC-S5 |
| §5-6 Cas et suivi | EX-CAS-01..08 | RG-020..025 | ARC §3.3 ; SEC-C1 |
| §7 Chat | EX-CHT-01..05 | RG-030, 031 | SEC-M6 |
| §8 Notifications | EX-NTF-01..04 | RG-032 | — |
| §9 Rapports | EX-RAP-01..08 | RG-033, 034 | ARC §3.2 |
| §10 Tableau de bord | EX-DSH-01..05 | — | ARC §3.2-3.3 |
| §11 Paramètres | EX-PAR-01..04 | RG-007, 033 | FSE F4 |
| §12 Journal | EX-JRN-01..04 | RG-040 | SEC-M4, M5 |
| §13 Droits | EX-CNF-01..04 | RG-041, 042 | SEC-M5 |
| §14 PWA/pages publiques | EX-PWA-01..04, EX-SEO | RG-045 | FSE-S1..S10, SEC-M8 |
