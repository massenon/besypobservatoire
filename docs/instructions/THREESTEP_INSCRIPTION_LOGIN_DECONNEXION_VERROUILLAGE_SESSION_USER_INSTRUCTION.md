# Inscription en 3 étapes, connexion, déconnexion, verrouillage et durée de session

> **Mise à jour 2026-12-07** : « Se souvenir de moi » autorisé (admin 24 h, pair 30 j) ; verrouillage tenu côté serveur ; masquage rapide (ADR-013). Voir [DECISIONS.md](DECISIONS.md).

Base technique : Laravel Fortify (actions `app/Actions/Fortify/*`, vues Livewire personnalisées via `Fortify::loginView()` etc.), Livewire 4. Politique détaillée : `SECURITE_LOGIN.md`. Ces parcours remplacent `register.php`, `index.php`, `admin/index.php`, `admin/register.php` (supprimé), `lock-screen.php`, `logout.php`.

## 1. Inscription du pair en 3 étapes (`/inscription`)
Principe : un seul composant `Auth\Inscription` (propriété `#[Url(as: 'etape')] int $step`), un Form Object par étape, barre de progression `<ol aria-label="Progression">` avec `aria-current="step"`. Les données sont gardées en **session serveur** (pas dans l'URL) ; retour arrière sans perte (WCAG 3.3.7). Aucun compte n'est créé avant la fin de l'étape 3.

| Étape | Contenu | Validation | Règles |
|---|---|---|---|
| 1 Identité | prénom, nom, sexe (facultatif), ville, pays | `required`, longueurs 2-80, caractères Unicode lettres | pas de donnée sensible superflue |
| 2 Compte et sécurité | e-mail, téléphone, mot de passe + confirmation (indicateur de robustesse, afficher/masquer) | e-mail `email:rfc,dns` unique (voir énumération), téléphone E.164 unique, mdp : SECURITE_LOGIN §1 | message d'unicité **neutre** : « Impossible de créer le compte avec ces informations » + e-mail d'information au titulaire existant |
| 3 Engagement et envoi | charte de confidentialité du pair (cases non précochées : confidentialité des victimes, usage des données, conditions), récapitulatif sans mot de passe, anti-robot (honeypot + temps minimal 3 s + throttle) | cases `accepted` | création du compte `en_attente`, e-mail de vérification, notification aux admins |

Après l'étape 3 : page « Vérifiez votre e-mail » (lien signé 60 min, renvoi limité 6/h, contrôle `verified`). Après vérification : « Votre compte est en attente d'approbation par un administrateur » (délai annoncé : 48 h ouvrées, à valider). L'approbation envoie un e-mail ; seul alors le statut passe `actif`.
```mermaid
flowchart LR
  E1[Étape 1 Identité] --> E2[Étape 2 Compte] --> E3[Étape 3 Engagement] --> C[Création en_attente]
  C --> M[E-mail de vérification] --> VF{Lien valide ?}
  VF -- oui --> AP[En attente d'approbation] --> ADM{Admin}
  ADM -- approuve --> OK[Actif + e-mail]
  ADM -- refuse --> KO[Refus + e-mail motif]
  VF -- non --> RE[Renvoi du lien]
```
Squelette Livewire :
```php
class Inscription extends Component
{
    #[Url(as: 'etape')] public int $step = 1;
    public IdentiteForm $identite; public CompteForm $compte; public EngagementForm $engagement;

    public function suivant(): void
    {
        match ($this->step) { 1 => $this->identite->validate(), 2 => $this->compte->validate(), };
        session()->put('inscription', ['identite' => $this->identite->all(), 'compte' => $this->compte->except('mot_de_passe', 'mot_de_passe_confirmation')]);
        $this->step++;
    }
    public function valider(CreateNewUser $creator): void
    {
        $this->engagement->validate();
        RateLimiter::hit('inscription:'.request()->ip());   // + vérif tentatives avant
        $creator->create([...$this->identite->all(), ...$this->compte->all()]);
        $this->redirectRoute('verification.notice', navigate: true);
    }
}
```
Le mot de passe n'est **jamais** stocké en session ; l'étape 2 est donc revalidée à l'étape 3 si la page a été rechargée (le champ est ressaisi).

## 2. Connexion (`/connexion`)
Champs : e-mail, mot de passe (`autocomplete="username"`/`current-password`, collage autorisé), « Se souvenir de moi » disponible pour tous (décoché par défaut) : 30 jours pour le pair, **24 h** pour admin/super admin, dont la 2FA reste obligatoire à chaque connexion complète. Lien « Mot de passe oublié ». Pas d'indication du rôle. Flux : throttle -> vérif -> statut -> 2FA -> rotation de session -> redirection prévue (`intended`) bornée à l'espace du rôle. Voir diagramme dans ARCHITECTURE_DES_PROCESSUS.
`Fortify::authenticateUsing` : charger l'utilisateur, `Hash::check` même si absent (mot de passe factice pour égaliser le temps), refuser si `status !== actif`, journaliser `login.succes|echec` (sans mot de passe, e-mail haché SHA-256 pour les échecs).

## 3. 2FA
- Admin/super admin : obligatoire (middleware `2fa.required` redirige vers `/profil/securite` tant que `two_factor_confirmed_at` est nul).
- Pair : proposée à l'inscription validée, activable dans le profil.
- TOTP (Fortify) + 8 codes de secours à usage unique, affichés une seule fois, téléchargeables ; régénération demande le mot de passe (`password.confirm`).
- Échecs : throttle `two-factor` 5/min.

## 4. Déconnexion
Bouton « Se déconnecter » = formulaire **POST** `@csrf` (jamais lien GET). Effets : `Auth::logout()`, `session()->invalidate()`, `regenerateToken()`, journal, redirection `/connexion` avec toast « Vous êtes déconnecté ». Déconnexion automatique sur toutes les fenêtres via événement `storage` (Alpine) : si une fenêtre se déconnecte, les autres basculent sur `/connexion`. Bouton « Se déconnecter de tous les appareils » (profil) : `Auth::logoutOtherDevices` + purge des sessions en base.

## 5. Durée de session et verrouillage
| Paramètre | Valeur | Config |
|---|---|---|
| Inactivité avant **verrouillage** | admin/super admin 10 min ; pair 15 min | `config/besypo.php` `session.lock_after` |
| Inactivité avant **expiration** (déconnexion) | admin 30 min ; pair 60 min | `SESSION_LIFETIME` + middleware |
| Durée absolue | 8 h (admin), 12 h (pair), « se souvenir » 30 j (pair, sans accès aux actions sensibles sans reconfirmation) | middleware `SessionAbsoluteTimeout` |
| Confirmation de mot de passe pour actions sensibles (export, suppression, changement mdp/2FA) | valable 15 min | `password.confirm` + `password_timeout` = 900 |

Verrouillage : l'état est tenu **côté serveur** (clé de session `verrouille`, middleware `AppliquerPolitiqueSession`, 423 pour les requêtes JSON/Livewire) ; un script (`resources/js/idle-lock.js`) compte l'inactivité (événements souris/clavier/tactile, `BroadcastChannel` pour synchroniser les onglets). À l'échéance : superpose une `<dialog>` modale « Session verrouillée » (focus piégé, fond flouté, **contenu masqué** `inert` + aria-hidden) demandant le mot de passe ; appel `wire:submit="deverrouiller"` qui vérifie le mot de passe (throttle 5/15 min, ensuite déconnexion). La page est remplacée par l'écran `/verrouillage` : un brouillon non envoyé est perdu (voir DECISIONS ADR-009). Si l'expiration serveur est atteinte pendant le verrou, le déverrouillage redirige vers `/connexion`. Avertissement 60 s avant expiration (toast avertissement avec bouton « Prolonger » qui appelle un ping `POST /session/ping`). Les requêtes Livewire reçoivent 419/401 : un intercepteur `Livewire.interceptRequest(...)` (API Livewire 4) affiche un toast « Session expirée » et redirige vers `/connexion?expire=1` (jamais d'écran d'erreur brut).
```mermaid
stateDiagram-v2
  [*] --> Active
  Active --> Verrouillée: inactivité > seuil
  Verrouillée --> Active: mot de passe correct
  Verrouillée --> Déconnectée: 5 échecs / expiration
  Active --> Déconnectée: expiration absolue / logout
  Déconnectée --> [*]
```

## 6. Écrans à livrer
`/connexion`, `/inscription` (3 étapes), `/verification-email`, `/en-attente-approbation`, `/mot-de-passe-oublie`, `/reinitialiser-mot-de-passe/{token}`, `/double-facteur`, `/verrouillage` (version plein écran de secours), `/profil/securite`, pages d'erreur 419/429. Tous : layout `auth`, `noindex`, un `h1`, focus placé sur le `h1` ou le premier champ en erreur après navigation.

## 7. Critères d'acceptation
- [ ] Impossible de créer un compte admin par formulaire ; `/admin/register` renvoie 404.
- [ ] Pas d'énumération : mêmes message et délai (± 100 ms) pour e-mail inconnu/connu à la connexion, l'inscription et le reset.
- [ ] Après inactivité 10 min (admin), l'écran verrouille ; contenu non lisible (inert), brouillon conservé.
- [ ] Déconnexion = POST ; une fenêtre déconnectée entraîne les autres.
- [ ] Session régénérée à la connexion, à la confirmation 2FA et au changement de mot de passe (test : ID de session différent).
- [ ] Compte `en_attente` ne peut pas se connecter ; compte `suspendu` est déconnecté à la prochaine requête.
