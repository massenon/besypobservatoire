# Architecture des processus métier de chaque page

Légende : **Acteur** = A (admin/super admin), P (pair), V (visiteur), Tous (connecté). Chaque page cible est un composant Livewire plein page (`#[Layout('layouts.app')]`) sauf mention. « Legacy » = fichier de `C:\Projects\sighcnt\besypo`. Les écrans legacy sont **reconstruits**, jamais portés (voir audits). Règles communes à toutes les pages : autorisation par Policy (ROLES_ET_PERMISSIONS), validation Form Object, journalisation (activitylog) des écritures, toast de résultat (TOAST_INSTRUCTION), états chargement/vide/erreur (STRICT_RESPECT_PAGE_STRUCTURE_INSTRUCTION).

## 1. Authentification et pages publiques
| Legacy | Objectif | Acteur | Entrées | Étapes | Règles métier | Sorties/États | Erreurs | Cible |
|---|---|---|---|---|---|---|---|---|
| `index.php` (login pair par e-mail) et `admin/index.php` (login admin par username) | Ouvrir une session | V | e-mail, mot de passe, (code 2FA) | 1 saisie 2 throttle 3 vérif statut `actif` 4 2FA si activée 5 rotation de session 6 redirection selon rôle | **Un seul** écran, identifiant = e-mail ; rôle jamais choisi par l'URL (S3) ; statut `en_attente`/`suspendu` refusé ; messages neutres | session ; redirections `/pair/tableau-de-bord` ou `/admin/tableau-de-bord` | « Identifiants invalides » (identique pour tout échec), 429 verrouillage | `Auth\Connexion` `/connexion` (anciennes URL `/admin` et `/` -> 301) |
| `register.php` (inscription pair) | Devenir pair | V | identité, contact, mot de passe, charte | wizard 3 étapes, vérif e-mail, **approbation admin** | e-mail/téléphone uniques, mdp politique SECURITE_LOGIN, compte `en_attente` (S4) | e-mail de vérification, notification aux admins | doublon (message neutre) | `Auth\Inscription` `/inscription` |
| `admin/register.php` | (inscription admin publique) | - | - | **SUPPRIMÉ** (S3) ; création par commande/seeder | - | - | - | aucune (404) |
| `forgot_password.php`, `admin/forgot_password.php` | Demander une réinitialisation | V | e-mail | envoi d'un lien signé (jeton haché, 60 min, usage unique) | réponse identique que le compte existe ou non (S2) | page « Si ce compte existe, un e-mail a été envoyé » | throttle | `Auth\MotDePasseOublie` |
| `recovery_password.php` (+`_sucess`) | Définir un nouveau mot de passe | V | jeton, e-mail, mdp x2 | validation jeton -> maj -> invalidation de toutes les sessions -> e-mail d'information | jeton jamais en query string seule d'un id (S2/E1) | succès -> `/connexion` | jeton expiré : page claire + nouvelle demande | `Auth\ReinitialiserMotDePasse` |
| `admin/lock-screen.php` | Verrouiller | Tous | mot de passe | inactivité -> overlay -> mdp -> reprise sans perte (brouillon conservé) | pas de redirection, état Livewire conservé | `Auth\Verrouillage` (composant overlay + route `/verrouillage`) | 5 échecs -> déconnexion | idem |
| `admin/logout.php`, `pair/logout.php` | Quitter | Tous | POST | invalider session, regénérer jeton CSRF, journaliser | POST uniquement (pas de GET) | `/connexion` + toast | - | action `Auth\Deconnexion` (bouton formulaire POST) |
| `privacy-policy.php`, `term-condition.php` | Information légale | V | - | rendu Blade statique | contenu validé par le juriste ; `index,follow` | page | - | `pages/confidentialite`, `pages/conditions`, + `mentions-legales`, `cookies` |
| `error-404/500.php` | Erreurs | V | - | vues `errors/*` | pas de détail technique ; `noindex` | code HTTP réel | - | `resources/views/errors/{403,404,419,429,500,503}.blade.php` |
| (nouveau) | Vérifier l'e-mail | V | lien signé | clic -> `verified_at` | lien signé expirant 60 min | page confirmation | lien expiré -> renvoi (throttle 6/h) | `Auth\VerificationEmail` |
| (nouveau) | 2FA | Tous | code TOTP / code de secours | activation, QR, codes de secours | obligatoire pour A/S | `Shared\Profil\Securite` | code erroné : throttle | `Auth\DoubleFacteur` |

```mermaid
flowchart TD
  A[Saisie e-mail + mdp] --> B{Throttle OK ?}
  B -- non --> X[429 verrouillage 15 min]
  B -- oui --> C{Identifiants valides ?}
  C -- non --> N[Message neutre + compteur]
  C -- oui --> D{Statut actif et e-mail vérifié ?}
  D -- non --> N2[Message neutre / page en attente d'approbation]
  D -- oui --> E{2FA activée ?}
  E -- oui --> F[Code TOTP] --> G
  E -- non --> H{Rôle A/S sans 2FA ?}
  H -- oui --> I[Forcer configuration 2FA]
  H -- non --> G[Rotation session + journal]
  I --> G
  G --> R{Rôle}
  R -- pair --> P[/pair/tableau-de-bord/]
  R -- admin --> Q[/admin/tableau-de-bord/]
```

## 2. Espace ADMIN
| Legacy | Objectif | Entrées | Étapes | Règles métier | Sorties / états | Erreurs | Cible |
|---|---|---|---|---|---|---|---|
| `admin/dashboard.php` | Vue d'ensemble | filtre période | KPIs, 10 dernières victimes, 5 derniers cas, graphiques, non-lus | agrégats SQL en cache 60 s ; chaque KPI cliquable | chargement squelette, vide | erreur de widget isolée | `Admin\Tableau Bord` `/admin/tableau-de-bord` |
| `add_pair.php`, `list_pair.php`, `edit_pair.php`, `list_guest.php` | Gérer les pairs | identité, contact, photo, rôle | créer (mot de passe temporaire à changer, e-mail d'invitation) / modifier / lister (filtre statut ; remplace « guest ») | unicité e-mail/téléphone ; photo : MIME réel, WebP, stockage privé | liste paginée 25 ; offcanvas CRUD | doublon | `Admin\Pairs\Index` + `Form` |
| `delete_pair.php`, `change_pair.php` | Suspendre/supprimer/promouvoir | id | **POST** + Policy + confirmation SweetAlert2 | suppression logique ; réaffectation obligatoire des victimes/cas du pair avant suppression ; pas d'auto-suppression ; promotion réservée à S | toast + journal | cas orphelins -> blocage explicite | actions de `Pairs\Index` |
| (nouveau) | Approuver inscriptions | liste en attente | approuver / refuser (motif) | e-mail au pair ; journal | KPI « en attente » | - | `Admin\Pairs\Approbations` |
| `add_victime.php`, `list_victimes.php`, `edit_victime.php`, `profile_victime.php`, `delete_victime.php` | Gérer les victimes | identité, contact, pair référent | créer (**une transaction**, pas de compte `users` en v1), fiche (onglets Infos / Cas / Historique), modifier, suppression logique | consentement requis à la création du premier cas ; suppression : double confirmation (MODAL_DELETE) ; cas liés archivés | liste filtrable (pair, ville, sexe) | doublon probable (même nom + date de naissance) : avertissement | `Admin\Victimes\{Index,Show,Form}` |
| `add_violence.php`, `list_violence.php`, `edit_violence.php`, `delete_violence.php` | Référentiel types de violence | libellé, description, statut | CRUD en offcanvas ; slug auto | libellé unique ; suppression impossible si utilisé -> désactiver | tableau | « utilisé par N cas » | `Admin\Referentiels\TypesViolence` |
| `add_category.php`, `list_categories.php`, `edit_category.php`, `delete_category.php` | Référentiel catégories | idem | idem | idem | idem | idem | `Admin\Referentiels\Categories` |
| `list_cas.php`, `view_cas.php` | Superviser les cas | filtres statut, pair, catégorie, violence, période | liste paginée côté serveur (le legacy chargeait tout), détail avec suivi | admin voit tout ; récit déchiffré à l'affichage et consultation journalisée | états du cas | 404 si hors portée | `Admin\Cas\{Index,Show}` |
| `add_suivicas.php`, `list_suivicas.php` | Suivre un cas | qualification, action, observation, date | ajouter/éditer/supprimer (logique) depuis le détail ; liste globale | auteur et horodatage automatiques ; modifiable 24 h par l'auteur, admin illimité | timeline | - | `Shared\Suivis\Timeline` |
| `chat.php`, `list_chat.php` | Dialoguer avec une victime | message | **Hors v1** (aucun compte victime) ; si activé : fil + `wire:poll` | ids séparés admin/victime (corrige le mélange legacy) | non-lus | - | `Admin\Chat\Thread` (v2) |
| `activities.php` | Journal | filtres acteur, action, période | liste, détail du diff | A : tous les journaux sauf accès sensibles ; contenu métier jamais affiché brut | pagination | - | `Admin\Journal\Index` |
| `rapport.php`, `rapport_general.php`, `rapport_pair.php`, `rapport_type_violence.php`, `rapport_category.php`, `rapport_type_service.php` | Statistiques | période, filtres | agrégats + graphiques (Chart.js chargé à la demande) | tests de **parité** de chiffres avec le legacy sur jeu importé ; seuil de confidentialité < 3 | KPI + graphique + tableau | - | `Admin\Rapports\*` |
| `export_cas.php`, `export_pair.php`, `export_victimes.php`, `partials/export.php` | Exporter | filtres, format | génération serveur en file (`ShouldQueue`), lien de téléchargement signé 15 min | permission `exports.exporter`, journalisé, colonnes minimales | toast + notification « export prêt » | - | `Admin\Exports\Index` |
| `settings.php`, `email-settings.php` | Paramètres | nom, coordonnées, logo, SMTP (S) | formulaire par onglets, test d'envoi | secrets chiffrés, jamais réaffichés | toast | échec SMTP : message clair | `Admin\Parametres\*` |
| `profile.php`, `edit_profile.php`, `change_password.php`, `profile_pair.php` (vide) | Profil | infos, mdp, 2FA, sessions | formulaires séparés | mdp : saisie du mot de passe actuel ; déconnexion des autres appareils | toast | - | `Shared\Profil\*` |

## 3. Espace PAIR
| Legacy | Objectif | Entrées | Étapes | Règles métier | Sorties | Cible |
|---|---|---|---|---|---|---|
| `pair/dashboard.php` | Mon activité | période | KPIs (mes cas, mes victimes, ouverts, clos), 5 derniers cas, répartition catégories/violences | portée pair stricte | cartes cliquables | `Pair\TableauBord` |
| `pair/add_victime.php` | Ajouter une victime | identité, contact | formulaire en 2 sections ; photo optionnelle | rattachée au pair connecté (jamais choisi par le client) | toast + redirection fiche | `Pair\Victimes\Form` |
| `pair/add_cas.php` (+ `new_victime`, `old_victime`) | Déclarer un cas | mode (nouvelle/existante), victime, catégorie, violence, service, date/heure, récit, **consentement** | wizard 4 étapes : 1 victime 2 qualification 3 récit 4 consentement + récapitulatif | **consentement obligatoire** (le legacy testait à l'envers) ; numéro `CAS-AAAA-NNNNNN` généré en transaction ; une transaction pour victime + cas ; brouillon auto en base (24 h) | cas `ouvert`, notification aux admins (sans contenu) | `Pair\Cas\Create` |
| `list_cas.php`, `view_cas.php` | Mes cas | filtres | liste + détail + suivi | 404 hors portée (S5) | tableau | `Pair\Cas\{Index,Show}` |
| `list_victimes.php` | Mes victimes | recherche | liste avec compteur de cas (eager `withCount`) | pas de N+1 | tableau | `Pair\Victimes\Index` |
| `list_pairs.php` | Annuaire pairs | - | **supprimé** (exposition) sauf décision client | - | - | - |
| `list_categories.php`, `list_violence.php` | Référentiels (lecture) | - | affichage | lecture seule | listes | `Pair\Referentiels` |
| `profile.php`, `settings.php`, `change-password.php` | Mon profil | - | idem admin | gardes de session (le legacy n'en avait pas) | toast | `Shared\Profil\*` |

```mermaid
sequenceDiagram
  actor P as Pair
  participant L as Pair\Cas\Create
  participant S as DeclarerCasService
  participant DB as Base
  participant N as Notifications
  P->>L: Étapes 1-3 (brouillon auto)
  P->>L: Étape 4 : consentement + valider
  L->>L: authorize('create', Cas) + validation
  L->>S: handle(DTO)
  S->>DB: BEGIN
  S->>DB: crée victime si nouvelle (pair_id = auth)
  S->>DB: crée cas + numéro unique (verrou)
  S->>DB: COMMIT
  S->>N: notifie les admins (sans contenu)
  L-->>P: toast succès + redirection fiche du cas
```

```mermaid
stateDiagram-v2
  [*] --> ouvert
  ouvert --> en_cours: premier suivi
  en_cours --> clos: clôture (motif)
  ouvert --> clos
  clos --> en_cours: réouverture (admin)
  clos --> archive: archivage (admin)
```

## 4. Processus transverses
```mermaid
flowchart LR
  I[Inscription pair] --> V[E-mail vérifié] --> AP{Admin approuve ?}
  AP -- oui --> ACT[Compte actif + e-mail] --> CAS[Déclare des cas]
  AP -- non --> REF[Refus + motif]
  CAS --> SUI[Suivi] --> CL[Clôture] --> RAP[Rapports agrégés]
```

## 5. Critères d'acceptation
- [ ] Chaque fichier legacy listé en §1-3 a une ligne cible ou une mention « supprimé » avec justification.
- [ ] Les trois diagrammes d'états/séquences sont couverts par des tests de feature.
- [ ] Aucune action destructrice accessible en GET.
- [ ] Parité chiffrée des 6 rapports vérifiée sur un jeu importé avant mise en production.
