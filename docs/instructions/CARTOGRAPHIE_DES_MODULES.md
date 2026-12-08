# Cartographie des modules

> **Mise à jour 2026-12-07** : identifiants publics = ULID (colonne `ulid`) ; statuts de cas `ouvert / en_cours / transmis / clos` ; pas de mode sombre. Voir [DECISIONS.md](DECISIONS.md).

Structure : `app/Livewire/{Auth,Admin,Pair,Public,Shared}`, `app/Models`, `app/Policies`, `app/Services` (cas d'usage), `app/Actions` (Fortify), `app/Notifications`, `resources/views/{layouts,livewire,components,pages}`. Tables : noms français pluriels (détail dans `BASE_DE_DONNEES`). Préfixes de routes : public `/`, auth `/connexion…`, admin `/admin/…`, pair `/pair/…`.

## 1. Vue d'ensemble et dépendances
```mermaid
flowchart LR
  AUTH[M1 Auth et compte] --> REF[M3 Référentiels]
  AUTH --> PAIRS[M2 Pairs et utilisateurs]
  REF --> VICT[M4 Victimes]
  PAIRS --> VICT
  VICT --> CAS[M5 Cas]
  REF --> CAS
  CAS --> SUIVI[M6 Suivi]
  CAS --> RAP[M8 Rapports et exports]
  CAS --> NOTIF[M9 Notifications]
  SUIVI --> NOTIF
  AUTH --> AUDIT[M10 Journal]
  CAS --> AUDIT
  PAIRS --> CHAT[M7 Messagerie, optionnel]
  PUB[M11 Public et légal]
  SET[M12 Paramètres]
```

## 2. Modules
Notation : P = permissions, T = tables, L = composants Livewire (`Livewire\…`), R = routes (nom).

### M1 Authentification et compte
- Sous-modules : inscription 3 étapes, connexion, 2FA, verrouillage, vérification e-mail, reset, profil, mot de passe, sessions actives.
- T : `users`, `password_reset_tokens`, `sessions`, `inscriptions_brouillons` (état du wizard, TTL 24 h), `two_factor_*` (colonnes Fortify).
- L : `Auth\InscriptionEtape1/2/3` (ou `Auth\Inscription` wizard), `Auth\Connexion`, `Auth\Verrouillage`, `Auth\DoubleFacteur`, `Auth\MotDePasseOublie`, `Auth\ReinitialiserMotDePasse`, `Shared\Profil\{Infos,MotDePasse,Securite,Sessions}`.
- R : `login`, `register`, `register.step`, `password.request`, `password.reset`, `verification.notice`, `two-factor.login`, `lock`, `profile`, `logout`.
- P : aucune pour l'accès ; `profil.modifier` pour tous les connectés. Dépend : M10 (journal), M9 (e-mails).

### M2 Pairs et utilisateurs (admin)
- Sous-modules : liste, fiche, création par admin, approbation des inscriptions, suspension/réactivation, suppression logique, attribution de rôle (S).
- T : `users`, `model_has_roles`, `roles`, `permissions`. Compteurs de cas par pair = requêtes agrégées.
- L : `Admin\Pairs\{Index,Show,Form,Approbations}`, `Admin\Utilisateurs\Roles`.
- R : `admin.pairs.index|show|create|edit|approbations`.
- P : `pairs.*`, `utilisateurs_roles.*`. Dépend : M1.

### M3 Référentiels
- Sous-modules : catégories, types de violence (slug unique, statut actif/inactif, ordre d'affichage), types de service (enum fixe en v1).
- T : `categories`, `types_violence`. Règle : suppression logique interdite si référencés par un cas (désactivation à la place).
- L : `Admin\Referentiels\{Categories,TypesViolence}` (table + offcanvas CRUD).
- R : `admin.categories.index`, `admin.violences.index`. Lecture pair : `pair.referentiels`.
- P : `referentiels.*`. Dépend : aucune.

### M4 Victimes
- Sous-modules : liste, fiche (infos + cas + suivi), création/édition, rattachement à un pair, (compte `victime` hors v1), restauration.
- T : `victimes` (ulid, prenom, nom, email, telephone, sexe, situation_matrimoniale, profession, date_naissance, pays, ville, adresse, photo_path, pair_id, consentement_at, deleted_at), `media`.
- L : `Admin\Victimes\{Index,Show,Form}`, `Pair\Victimes\{Index,Show,Form}`.
- R : `admin.victimes.*`, `pair.victimes.*`.
- P : `victimes.*`. Dépend : M2, M3. Données sensibles : chiffrement applicatif des champs `telephone`, `adresse`, `email` (cast `encrypted`) si le client l'impose.

### M5 Cas
- Sous-modules : déclaration (wizard nouvelle victime / victime existante), liste, détail, clôture, attribution, filtre par statut.
- T : `cas` (ulid, numero unique, victime_id, pair_id, categorie_id, type_violence_id, type_service, date_cas, heure_cas, recit (chiffré), statut, clos_at, deleted_at).
- L : `Pair\Cas\{Create,Index,Show}`, `Admin\Cas\{Index,Show,Attribution}`.
- R : `pair.cas.*`, `admin.cas.*`.
- P : `cas.*`. Dépend : M3, M4. Règle : consentement obligatoire ; numéro généré dans une transaction (séquence annuelle).

### M6 Suivi
- T : `suivis` (cas_id, auteur_id, qualification, action, observation, date_suivi, deleted_at).
- L : `Shared\Suivis\{Timeline,Form}` embarqué dans `Show` d'un cas.
- R : actions Livewire sur la page cas (pas de page dédiée) ; page liste admin `admin.suivis.index`.
- P : `suivis.*`. Dépend : M5, M9.

### M7 Messagerie (optionnel, v2)
- T : `conversations`, `messages` (sender_id polymorphe user/victime, lu_at). L : `Admin\Chat\Thread` (`wire:poll.15s` ou Reverb). Hors v1 si pas de compte victime.

### M8 Rapports et exports
- Rapports : général, par mois et sexe, par pair, par type de violence, par catégorie, par type de service. Requêtes agrégées mises en cache 5 min, filtrables par période (année incluse, corrige le legacy « mois sans année »).
- T : lecture seule (vues SQL `v_stats_*` optionnelles). L : `Admin\Rapports\{General,Mensuel,Pairs,Violences,Categories,Services}`, `Admin\Exports\Index`. Export serveur : `maatwebsite/excel` + `dompdf` (à installer au moment du développement, pas ici). R : `admin.rapports.*`, `admin.exports.*`.
- P : `rapports.voir`, `exports.exporter`. Règle : seuil de confidentialité (pas de cellule < 3 individus dans les rapports exportables).

### M9 Notifications
- T : `notifications` (Laravel), `preferences_notifications`. L : `Shared\Notifications\{Cloche,Centre,Preferences}`. R : `notifications.index|preferences`. Voir NOTIFICATIONS_SYSTEMS_INSTRUCTION.

### M10 Journal d'activité
- T : `activity_log` (spatie). L : `Admin\Journal\Index`. R : `admin.journal`. P : `journal.*`. Observers sur tous les modèles métier.

### M11 Public et légal
- Pages : accueil/présentation, mentions légales, confidentialité, conditions, cookies, erreurs 403/404/419/429/500/503, page hors-ligne PWA. L : Blade statique + `Public\Contact` (optionnel). `sitemap.xml`, `robots.txt` dynamiques.

### M12 Paramètres
- T : `parametres` (clé/valeur typée, singleton remplaçant `system_setting`), logo en `media`. L : `Admin\Parametres\{General,Mail,Securite}`. P : `parametres.*`.

## 3. Tableau routes -> permission (extrait obligatoire à maintenir)
| Route | Middleware | Permission |
|---|---|---|
| `GET /pair/cas` | auth, verified, active, role:pair | `cas.voir` (scope pair) |
| `GET /pair/cas/{cas:ulid}` | idem | policy `view` |
| `GET /admin/pairs` | auth, verified, active, 2fa.required, role:admin\|super_admin | `pairs.voir` |
| `GET /admin/exports` | idem | `exports.exporter` |
| `GET /admin/journal` | idem | `journal.voir` |

## 4. Critères d'acceptation
- [ ] Chaque module a ses dossiers Livewire/Policy/tests listés ci-dessus et rien d'autre.
- [ ] Aucune dépendance circulaire entre services (vérifiée par Deptrac ou revue : M5 ne dépend pas de M8).
- [ ] Chaque table du §2 existe dans `BASE_DE_DONNEES` ; tout écart est corrigé dans les deux documents.
