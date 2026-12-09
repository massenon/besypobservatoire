# Rôles et permissions

> **Mise à jour 2026-12-07** : rôles `super_admin`, `admin`, `pair` uniquement (pas de modérateur, pas de victime, pas de `guest`) ; chat interne ; ULID. Voir [DECISIONS.md](DECISIONS.md).

Outil : `spatie/laravel-permission` (rôles + permissions en base), Policies Laravel pour la portée par objet, `spatie/laravel-activitylog` pour la trace. Table d'utilisateurs unique `users` ; plus aucune colonne `type_admin` ni `status` « en ligne » (legacy S3).

## 1. Rôles
| Rôle | Création | Périmètre | 2FA |
|---|---|---|---|
| `super_admin` | Seeder / `php artisan besypo:creer-super-admin` uniquement (jamais par formulaire) | Tout, y compris rôles, config, journal complet, purge | Obligatoire |
| `admin` | Créé par un super admin ou promu par un admin habilité | Tout l'Observatoire sauf gouvernance (rôles, secrets, purge) | Obligatoire |
| `pair` (libellé « pair éducateur ») | Auto-inscription en 3 étapes puis **approbation** par un admin | **Ses** victimes et **ses** cas uniquement | Recommandée |
| *(aucun rôle victime)* | Les victimes **n'ont pas accès** à l'application (décision client 2026-12-07) | n/a | n/a |

Un utilisateur a **un seul rôle principal** (simplicité, pas de cumul). Statuts de compte : `en_attente` (e-mail non vérifié ou non approuvé), `actif`, `suspendu`, `archive`. Seul `actif` peut ouvrir une session (R-ROLE-1).

## 2. Permissions (nommage `module.action`)
Actions : `voir` (liste), `consulter` (détail), `creer`, `modifier`, `supprimer`, `exporter`, `restaurer`, `approuver`, `attribuer`.
Modules : `tableau_bord`, `pairs`, `victimes`, `cas`, `suivis`, `referentiels` (catégories + types de violence), `rapports`, `exports`, `chat`, `notifications`, `journal`, `parametres`, `utilisateurs_roles`.

## 3. Matrice (S = super admin, A = admin, P = pair éducateur ; « * » = portée limitée à ses données ; « - » = interdit)
| Module \ Action | voir | consulter | créer | modifier | supprimer | exporter | autres |
|---|---|---|---|---|---|---|---|
| tableau_bord | S A P* | - | - | - | - | - | pair : ses données seulement, aucun total global (D-64) ; recherche globale limitée au périmètre et aux modules autorisés (D-65) |
| pairs | S A | S A | S A | S A | S A (logique) | S A | approuver, suspendre : S A |
| victimes | S A P* | S A P* | S A P | S A P* | S A | S A | restaurer : S A |
| cas | S A P* | S A P* | S A P (sans consentement actif : avec justification, D-46) | S A P* (tant que le statut n'est pas final) | S A | S A | attribuer (D-45, écran sur la fiche et en lot) : S A ; terminer (clos, perdu de vue, abandonné) : A S P* (un pair ne termine pas un cas d'âge non précisé, D-47) ; rouvrir : S A |
| suivis | S A P* | S A P* | S A P* | S A P* (auteur, 24 h) | S A | - | - |
| referentiels | S A P (lecture) | idem | S A | S A | S A (si non utilisé) | - | - |
| rapports | S A P* | S A P* | - | - | - | S A | pair (D-56, confirmé par l'utilisateur en phase 8, D-66) : rapports de SES cas seulement (`/pair/rapports`), effectifs inférieurs au seuil masqués (D-57), jamais d'export |
| exports | - | - | - | - | - | S A (permission `exports.exporter`, + permission du module : `rapports.exporter`, `cas.exporter`, `victimes.exporter`, `pairs.exporter`) | mot de passe confirmé, journalisé, URL signée à usage unique (D-59) ; `victimes.exporter_donnees_sensibles` : S seulement |
| chat (interne au personnel) | S A P* | S A P* | S A P | - | - | - | jamais avec la victime |
| notifications | tous (les siennes) | tous | - | marquer lu : tous | supprimer : tous (les siennes) | - | - |
| journal | S A (A : sans données sensibles) | S A | - | - | purge : S | S | - |
| parametres | S A | - | - | S A (secrets : S) | - | - | - |
| utilisateurs_roles | S | S | S | S | S | - | A peut approuver/suspendre un pair |

## 4. Portées de données (R-SCOPE)
R-SCOPE-1. Un pair ne voit **que** les victimes où `victimes.pair_id = auth()->id()` et les cas dont `cas.pair_id = auth()->id()`. Un **global scope** `PairScope` est appliqué par défaut aux modèles `Victime`, `Cas`, `Suivi` quand l'utilisateur a le rôle `pair` ; l'admin utilise `withoutGlobalScope` explicitement et uniquement dans `app/Livewire/Admin/**`.
R-SCOPE-2. Les identifiants exposés en URL sont des **ULID** (colonne `ulid`, route model binding sur `ulid`). Jamais d'id séquentiel (legacy S5).
R-SCOPE-3. Le pair ne voit pas la liste des autres pairs (annuaire legacy supprimé, à confirmer avec le client). Il voit les référentiels en lecture seule.
R-SCOPE-4. Aucun rôle modérateur (supprimé le 2026-12-07).
R-SCOPE-5. Tout accès refusé renvoie **404** pour un objet hors portée (ne pas révéler l'existence) et 403 pour une action interdite sur un objet visible.

## 5. Policies
```php
// app/Policies/CasPolicy.php
class CasPolicy
{
    public function before(User $u): ?bool { return $u->hasRole('super_admin') ? true : null; }
    public function viewAny(User $u): bool { return $u->can('cas.voir'); }
    public function view(User $u, Cas $c): bool
    {
        return $u->can('cas.consulter') && ($u->hasRole('admin') || $c->pair_id === $u->id);
    }
    public function create(User $u): bool { return $u->can('cas.creer'); }
    public function update(User $u, Cas $c): bool
    {
        if ($c->statut->estFinal()) { return false; } // lecture seule pour tous : un admin rouvre d'abord (D-44)
        return $u->can('cas.modifier') && ($u->hasRole('admin') || $c->pair_id === $u->id);
    }
    public function delete(User $u, Cas $c): bool { return $u->can('cas.supprimer'); }
}
```
Policies à créer : `CasPolicy`, `VictimePolicy`, `SuiviPolicy`, `PairPolicy` (sur `User` ciblé : un admin ne peut pas modifier un super admin ; nul ne peut se supprimer/rétrograder lui-même), `ReferentielPolicy`, `RapportPolicy`, `ExportPolicy`, `JournalPolicy`. Enregistrement automatique par convention de nommage.

## 6. Application dans le code (règles)
R-APP-1. Chaque route privée porte `auth`, `verified`, `active` (middleware maison), `2fa.required` (selon rôle) et soit `can:` soit `role:`.
R-APP-2. Chaque composant Livewire appelle `$this->authorize()` dans `mount()` **et** dans chaque action publique (une action Livewire est un endpoint HTTP : ne jamais faire confiance à l'UI masquée).
R-APP-3. Les propriétés publiques Livewire portant un identifiant sont `#[Locked]`.
R-APP-4. Blade : `@can('cas.creer')` pour masquer, jamais pour protéger.
R-APP-5. Seeder `RolesAndPermissionsSeeder` idempotent (`firstOrCreate`, `syncPermissions`), suivi de `php artisan permission:cache-reset`.
R-APP-6. Tout changement de rôle/permission est journalisé (log `acces`).

## 7. Tests exigés (extraits, voir PLAN_DE_TESTS)
- Pair A ne peut ni lister, ni ouvrir (404), ni modifier, ni exporter un cas du pair B (boucle sur toutes les routes `/pair/**`).
- Anonyme : 302 vers `/connexion` sur toute route privée ; aucun DELETE/GET destructif.
- Pair : 403 sur `/admin/**`. Admin sans 2FA configuré : redirection vers la configuration 2FA.
- Un compte `en_attente` ou `suspendu` ne se connecte pas (message neutre).

## 8. Critères d'acceptation
- [ ] Aucune route privée sans `can:` ou `role:` (script : `php artisan route:list --json` + vérif middleware).
- [ ] Matrice §3 testée par tests Pest paramétrés.
- [ ] Aucun id séquentiel visible dans une URL ou un attribut HTML.
- [ ] Tentative IDOR journalisée (`acces.refuse`) sans contenu métier.

## 9. Questions ouvertes
Le pair peut-il voir l'annuaire des pairs ? Un pair peut-il clore un cas ou seulement un admin ? Un cas peut-il être transféré à un autre pair (attribution) ?
