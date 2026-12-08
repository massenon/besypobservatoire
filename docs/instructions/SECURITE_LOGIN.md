# Sécurité de la connexion et de l'application

> **Mise à jour 2026-12-07** : politique de session confirmée, « se souvenir de moi » autorisé (24 h admin / 30 j pair), build CSP de Livewire, pas de rôle modérateur, ULID. Voir [DECISIONS.md](DECISIONS.md).

Complète `THREESTEP_…`. Chaque règle est testable. Aucune valeur secrète ne figure dans ce document ni dans le code.

## 1. Mots de passe (R-PWD)
R-PWD-1 Longueur minimale **12** (le legacy exigeait 9 : `mb_strlen <= 8`), maximum 128, tous caractères Unicode, espaces autorisés. R-PWD-2 `Password::min(12)->uncompromised(3)` (liste de fuites, k-anonymat) ; pas de règle « 1 majuscule + 1 symbole » imposée, mais refus des mots trop proches de l'e-mail/nom. R-PWD-3 Hachage `bcrypt` rounds 12 (`BCRYPT_ROUNDS=12`) ou Argon2id ; `Hash::needsRehash` à la connexion. Les hash bcrypt `$2y$` legacy restent valides à l'import. R-PWD-4 Collage autorisé (WCAG 3.3.8). R-PWD-5 Changement : mot de passe actuel requis, nouveau ≠ 5 derniers (table `password_histories`), toutes les autres sessions invalidées, e-mail d'information. R-PWD-6 Mot de passe temporaire d'un compte créé par admin : à changer à la première connexion (`must_change_password`), valable 72 h.

## 2. Limitation de tentatives et verrouillage (R-RATE)
R-RATE-1 Connexion : clé `strtolower(email)|ip`, **5 tentatives/minute** ; après 5 échecs consécutifs, verrouillage progressif du compte 15 min puis 1 h (colonne `locked_until`), compteur remis à zéro au succès. Réponse 429 neutre avec `Retry-After`. R-RATE-2 Limite IP seule : 30/min. R-RATE-3 Inscription : 5/h/IP ; reset : 6/15 min/IP et 3/h/e-mail ; renvoi de vérification 6/h ; 2FA 5/min ; déverrouillage de session 5/15 min. R-RATE-4 Notification à l'utilisateur lors d'un verrouillage (e-mail sans détail IP complet) ; alerte admin après 20 échecs/h sur le même compte. R-RATE-5 Limiteurs définis dans `AppServiceProvider::boot` avec `RateLimiter::for`, stockage cache `redis`/`database` (pas `file` en prod).

## 3. Session et cookies (R-SES)
`.env` de production (valeurs non secrètes) :
```
SESSION_DRIVER=database   SESSION_LIFETIME=60   SESSION_ENCRYPT=true
SESSION_SECURE_COOKIE=true   SESSION_HTTP_ONLY=true   SESSION_SAME_SITE=lax
SESSION_COOKIE=__Host-besypo_session   (Secure + path=/ + sans domain)
```
R-SES-1 `session()->regenerate()` à la connexion, après 2FA, après changement de mot de passe/rôle. R-SES-2 Cookies `HttpOnly`, `Secure`, `SameSite=Lax` (Strict pour le cookie « se souvenir » non retenu). Le cookie legacy `BESYP=pair` n'existe plus. R-SES-3 Table `sessions` consultable par l'utilisateur (appareil, IP tronquée, dernière activité) avec révocation. R-SES-4 Timeouts : voir THREESTEP §5 (admin : verrouillage 10 min, expiration 30 min ; pair : 15 min, 60 min ; `SESSION_LIFETIME=60` = maximum, la politique par rôle est appliquée par le middleware `AppliquerPolitiqueSession`). Cookie « se souvenir de moi » : 24 h pour les admins (2FA exigée à chaque connexion complète), 30 jours pour les pairs. R-SES-5 Pas de service worker qui mette en cache des pages privées (PERFORMANCE_LOAD_FAST §PWA).

## 4. En-têtes HTTP (R-HDR) – middleware `SecurityHeaders` (global)
```
Strict-Transport-Security: max-age=31536000; includeSubDomains
X-Content-Type-Options: nosniff
Referrer-Policy: strict-origin-when-cross-origin
Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=()
Cross-Origin-Opener-Policy: same-origin
Content-Security-Policy: default-src 'self'; script-src 'self' 'nonce-{nonce}'; style-src 'self' 'nonce-{nonce}'; img-src 'self' data:; font-src 'self'; connect-src 'self'; frame-ancestors 'none'; base-uri 'self'; form-action 'self'
Cache-Control: no-store   (toutes les réponses authentifiées ; pages privées jamais mises en cache)
X-Robots-Tag: noindex, nofollow   (zones privées)
```
R-HDR-1 Nonce généré par requête (`Vite::useCspNonce()`), passé aux balises `<script>`/`<style>` inline (Livewire 4 embarque le build **CSP** d'Alpine : `config/livewire.php` `'csp_safe' => true`, pas de `unsafe-eval`). R-HDR-2 Pas de CDN : assets Vite locaux (aussi bon pour la performance). R-HDR-3 Tester avec securityheaders.com / Mozilla Observatory ≥ A.

## 5. CSRF, énumération, réponses neutres (R-NEU)
R-CSRF-1 `@csrf` partout (Livewire l'intègre) ; aucune écriture en GET ; routes destructrices en `DELETE`/`POST`. R-CSRF-2 419 -> toast « Session expirée » + redirection `/connexion`. R-NEU-1 Un seul message d'échec de connexion : « Identifiants invalides ou compte indisponible ». R-NEU-2 Reset/inscription/renvoi de vérification : réponse identique et temps comparable (`usleep` aléatoire 50-150 ms, e-mail envoyé en file). R-NEU-3 Hors portée = 404 (pas 403). R-NEU-4 Pas de message d'exception en production (`APP_DEBUG=false`), ID de corrélation affiché (`Ref. 8F3A…`) pour le support.

## 6. Réinitialisation (R-RST)
Broker Laravel `password_reset_tokens` : jeton aléatoire 64 hex **haché**, expiration 60 min, **usage unique** (supprimé à l'usage), un seul jeton actif par compte, lien dans l'e-mail uniquement (jamais renvoyé à l'écran), `throttle` 1 demande/min/e-mail. Après reset : invalidation de toutes les sessions + `remember_token` renouvelé + e-mail de confirmation. Les jetons legacy `admin.token` ne sont **pas** importés.

## 7. Journalisation (R-LOG)
Canal `securite` (fichier quotidien 30 j, hors webroot) + activitylog `acces`. Événements : login succès/échec, verrouillage, 2FA activée/échouée, reset demandé/utilisé, changement de mot de passe/rôle/e-mail, session révoquée, accès refusé (403/404 IDOR), export, suppression. Champs : horodatage, user_id, type, IP tronquée (/24 IPv4, /48 IPv6), user-agent résumé, corrélation. **Interdit** : mot de passe, jeton, récit, identité de victime, e-mail en clair pour les échecs (haché). Conservation 12 mois (à valider juridiquement), purge planifiée.

## 8. Autres contrôles
Uploads : MIME réel (`finfo`), extensions blanches (jpg, png, webp), 2 Mo max, ré-encodage image (supprime EXIF/GPS), stockage `storage/app/private`, nom aléatoire, jamais dans `public/` (legacy E5). XSS : Blade `{{ }}` ; `{!! !!}` interdit sauf contenu purifié (`mews/purifier`) ; revue CI par grep. Injection SQL : Eloquent/Query Builder uniquement, `DB::raw` listé et relu. Fichiers sensibles : webroot `public/`, `.env` hors web, `error_log`, `*.sql`, `php.ini`, `.user.ini`, `base.apk` jamais copiés ; `.gitignore` les couvre ; règle serveur : refus `/.env`, `/storage`, `/vendor`. Dépendances : `composer audit` et `npm audit` en CI. Chiffrement des champs sensibles (`recit`, `adresse`, `telephone`) via cast `encrypted` ; `APP_KEY` sauvegardée hors dépôt, rotation documentée.

## 9. Remédiation des failles critiques de l'audit
| Faille | Remédiation précise | Test d'acceptation |
|---|---|---|
| **C1** suppressions/promotion sans auth + SQLi | Scripts `delete_*.php`/`change_pair.php` supprimés. Routes `DELETE` + `auth` + Policy + `SoftDeletes` + activitylog + confirmation. Eloquent partout. | Anonyme `DELETE /admin/victimes/{uuid}` -> 302 `/connexion` ; pair -> 403 ; GET -> 405 ; aucune ligne supprimée. |
| **C2** reset = prise de contrôle | Broker Laravel (jeton haché, 60 min, usage unique, e-mail), réponse neutre, throttle, invalidation sessions. | Demande sur e-mail inexistant/existant : même réponse ; jeton réutilisé -> refus ; jeton +61 min -> refus. |
| **C3** inscription admin publique, pas de contrôle de rôle | `/admin/register` supprimé ; rôles spatie ; admin créé par commande ; 2FA admin obligatoire ; middleware `role:` sur `/admin/**` ; login unique avec contrôle statut/rôle. | Auto-inscrit -> `en_attente`, pas de session ; pair sur `/admin` -> 403. |
| **C4** IDOR victimes/cas | Scope global pair + Policies + ULID + 404 hors portée ; pagination côté serveur. | Test boucle sur 50 ULID d'un autre pair -> 404 partout. |
| **C5** fichiers sensibles servis | Webroot `public/` ; `.env` ; logs `storage/logs` ; APK/exemples/`php.ini` non importés ; **rotation des identifiants BD/SMTP legacy** (considérés compromis) ; `APP_DEBUG=false`. | `curl -I /.env`, `/error_log`, `/storage/logs/laravel.log`, `/composer.json` -> 404/403. |
| E1 SQLi | Eloquent ; interdiction de `DB::raw` avec entrée utilisateur ; analyse statique (Larastan niveau 6+). | `grep -rn "DB::raw\|whereRaw" app` relu ligne à ligne. |
| E2 CSRF | Jeton automatique ; verbes HTTP corrects. | Requête POST sans jeton -> 419. |
| E3 sessions | §3 ; régénération ; cookies sécurisés. | Voir §3. |
| E4 données accessibles à tous les pairs | Portée pair ; annuaire supprimé ; pas de rôle modérateur ; journal des consultations. | Voir ROLES_ET_PERMISSIONS §7. |
| E5 uploads | §8. | Fichier `.php` renommé `.jpg` -> refusé. |
| E6 XSS | Échappement Blade, CSP avec nonce. | Saisie `<script>` stockée -> affichée en texte. |
| E7 en-têtes/erreurs | §4, `APP_DEBUG=false`. | Observatory ≥ A. |

## 10. Critères d'acceptation
- [ ] Tous les tests §9 automatisés (Pest) et verts.
- [ ] `composer audit` sans vulnérabilité haute.
- [ ] Aucun secret dans le dépôt (`gitleaks detect`).
- [ ] Rotation des secrets legacy confirmée par écrit par le responsable infra.
