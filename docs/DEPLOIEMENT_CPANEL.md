# DEPLOIEMENT_CPANEL : mise en production sur hébergement mutualisé cPanel

Projet **besypo-laravel**. Version 0.1, 7 décembre 2026 (phase 0). Contraintes : pas de démon permanent, pas de Node en production, pas de Reverb obligatoire (ADR-014). Aucun secret dans ce document : toutes les valeurs sensibles sont saisies sur le serveur.

## 1. Disposition des fichiers

### Variante A (recommandée) : application hors de `public_html`
```
/home/COMPTE/besypo/            code de l'application (app, vendor, storage, .env…)  : NON accessible par le web
/home/COMPTE/public_html/       contenu de besypo/public/ (index.php, build/, .htaccess)
```
1. Déposer le projet (archive construite en CI : `vendor/` installé avec `composer install --no-dev --optimize-autoloader`, `public/build/` déjà compilé et commité) dans `/home/COMPTE/besypo/`.
2. Copier le contenu de `besypo/public/` dans `public_html/` (ou faire de `public_html` un lien symbolique vers `besypo/public` si l'hébergeur l'autorise).
3. Dans `public_html/index.php`, remplacer les deux chemins relatifs `__DIR__.'/../…'` par `__DIR__.'/../besypo/…'` (autoload et bootstrap). Un modèle est fourni : `deploy/cpanel/index.php.exemple`.
4. Garder `public_html/.htaccess` (version durcie du dossier `public/`).

### Variante B : tout le projet dans `public_html`
Déconseillée (le code est sous la racine web). Si inévitable : copier `deploy/cpanel/htaccess-racine` en `public_html/.htaccess`. Il redirige vers `public/` et **interdit** `.env`, `vendor`, `storage`, `app`, `database`, `docs`, `composer.*`, dumps, journaux. Vérifier après déploiement (§5).

## 2. Configuration
1. PHP 8.3 (cPanel > « Sélectionner la version de PHP »), extensions : `mbstring, openssl, pdo_mysql, intl, gd, zip, curl, fileinfo, xml, ctype`. OPcache activé.
2. Créer la base MySQL et l'utilisateur dédié dans cPanel (droits limités à cette base).
3. Créer `/home/COMPTE/besypo/.env` à partir de `.env.example` : `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://…`, identifiants BD, SMTP (`MAIL_*`), `SESSION_SECURE_COOKIE=true`, `SESSION_COOKIE=__Host-besypo_session`, `SESSION_ENCRYPT=true`, `CACHE_STORE=database`, `QUEUE_CONNECTION=database`, `PASSWORD_CHECK_BREACHES=true`. **Ne jamais committer `.env`.**
4. Une seule fois : `php artisan key:generate --force`, puis **sauvegarder `APP_KEY` hors serveur** (sans elle, les champs chiffrés sont perdus).
5. `php artisan migrate --force`, `php artisan db:seed --class=RolesAndPermissionsSeeder --force`, `php artisan db:seed --class=ParametresSeeder --force` (jamais `DemoSeeder` : refuse hors `local`).
6. Premier administrateur : `php artisan besypo:creer-super-admin` (mot de passe saisi de façon masquée, ou `--generer-mot-de-passe` : affiché une seule fois). La 2FA est exigée à la première connexion.
7. Optimisations : `php artisan optimize` (config, routes, vues, événements). Droits d'écriture sur `storage/` et `bootstrap/cache/` uniquement.

## 3. Tâches planifiées (pas de démon)
Dans cPanel > « Tâches cron », **une** ligne chaque minute :
```
* * * * * /usr/local/bin/php /home/COMPTE/besypo/artisan schedule:run >> /dev/null 2>&1
```
Le planificateur (`routes/console.php`) lance aussi, chaque jour : `besypo:rappeler-cas-sans-suivi` (07:30), `besypo:resume-quotidien` (08:00) et `besypo:purger-notifications` (03:15) ; le fuseau est celui de `APP_TIMEZONE`. Il lance `queue:work --stop-when-empty --max-time=50` chaque minute (e-mails de réinitialisation, notifications). Pas de `queue:listen`, pas de Supervisor, pas de Reverb : le chat (phase 6) utilisera `wire:poll.visible`.

## 4. Sauvegardes (cron, chiffrées)
Script à placer **hors** de `public_html` (par exemple `/home/COMPTE/outils/sauvegarde-bd.sh`), lancé chaque nuit :
```
mysqldump --single-transaction --no-tablespaces -u UTILISATEUR -p"$MOT_DE_PASSE" BASE | gzip | openssl enc -aes-256-cbc -pbkdf2 -salt -pass file:/home/COMPTE/outils/.cle-sauvegarde -out /home/COMPTE/sauvegardes/bd-$(date +%F).sql.gz.enc
find /home/COMPTE/sauvegardes -name 'bd-*.enc' -mtime +35 -delete
```
- Les identifiants viennent d'un fichier `~/.my.cnf` (droits 600) ou de variables lues depuis le `.env` : jamais en clair dans la crontab ni dans un dépôt ; la clé de chiffrement est stockée hors serveur et copiée dans un coffre.
- Copie hors hébergement (autre fournisseur ou poste de BESYP) au moins hebdomadaire ; conservation 35 jours (EX-CNF-17).
- Sauvegarder aussi `storage/app/private` (pièces jointes, consentements signés), `APP_KEY` et `BESYPO_HASH_KEY` (décision D-30).
- **Clés (risque R-08)** : `APP_KEY` chiffre les identités, adresses, récits et noms de fichiers ; `BESYPO_HASH_KEY` calcule les empreintes de recherche (nom, téléphone, e-mail) et de doublon. Les copier dans un coffre hors serveur, séparément des sauvegardes de base ; ne jamais les régénérer sur une base qui contient des données. Perdre `APP_KEY` rend les données illisibles ; changer `BESYPO_HASH_KEY` impose de recalculer les empreintes (la recherche exacte et les doublons ne trouvent plus rien jusque-là).
- Test de restauration obligatoire avant la mise en service (phase 11) : déchiffrer, importer dans une base vide, vérifier la connexion et le déchiffrement d'un champ.

## 5. Vérifications après déploiement
```
curl -sI https://DOMAINE/.env                       -> 403 ou 404
curl -sI https://DOMAINE/composer.json              -> 403 ou 404
curl -sI https://DOMAINE/storage/logs/laravel.log   -> 403 ou 404
curl -sI https://DOMAINE/vendor/autoload.php        -> 403 ou 404
curl -sI https://DOMAINE/connexion                  -> en-têtes CSP, HSTS, X-Robots-Tag: noindex, Cache-Control: no-store
```
Puis : connexion, activation 2FA, verrouillage, masquage rapide, e-mail de réinitialisation (SMTP), `php artisan about`, absence d'erreur dans `storage/logs/`.

## 6. Mise à jour et retour arrière
1. Mettre en maintenance : `php artisan down --secret=…` (jeton saisi sur le serveur).
2. Sauvegarde BD et fichiers (§4), puis déposer la nouvelle version, `php artisan migrate --force`, `php artisan optimize:clear && php artisan optimize`, `php artisan up`.
3. Retour arrière : restaurer le code précédent et la sauvegarde BD si une migration a changé le schéma (les migrations sont réversibles mais ne pas compter dessus pour des données).

## 7. Mesure d'audience Matomo (facultatif)
Installer Matomo sur un sous-domaine séparé (PHP + MySQL, compatible cPanel), activer l'anonymisation de l'IP, créer le site, puis renseigner `MATOMO_URL` et `MATOMO_SITE_ID` dans `.env`. Le suivi ne se déclenche que sur les pages publiques et après consentement ; la CSP n'autorise que ce domaine.

## 8. Performance et PWA (phase 9)
**OPcache : obligatoire en production.** Sans OPcache, chaque requête recompile le framework : le LCP des écrans connectés passe d'environ 1 s à 2 à 3 s (mesures de la phase 8 et de la phase 9, voir PLAN_IMPLEMENTATION). Dans cPanel > « Sélectionner la version de PHP » > Options, vérifier `opcache.enable = 1` (extension `opcache` cochée), `opcache.memory_consumption = 128` (ou plus), `opcache.max_accelerated_files = 10000`, `opcache.validate_timestamps = 1` avec `opcache.revalidate_freq = 60` (ou `0` et vider OPcache à chaque déploiement). Contrôle : `php -i | grep opcache.enable` en SSH, et `php artisan about`.
**Compression et cache** : le fichier `public/.htaccess` active Brotli (`mod_brotli`) ou gzip (`mod_deflate`) pour le CSS, le JS, le HTML, le JSON et le manifeste, un cache immuable d'un an pour `/build/assets/` (noms hachés par Vite) UNIQUEMENT, 30 jours pour `/images/`, 1 jour pour `favicon.ico` et le manifeste, et ne marque `immutable` aucune réponse d'erreur. Les modules `mod_headers`, `mod_filter` et `mod_deflate` sont présents sur EasyApache 4 ; si un module manque, le bloc correspondant est ignoré sans erreur. En secours, le middleware `CompresserReponse` compresse les réponses générées par PHP (gzip, Brotli si l'extension existe) : désactivable par `COMPRESSION_APPLICATIVE=false` si le serveur compresse déjà. Contrôle :
```
curl -sI -H "Accept-Encoding: br, gzip" https://DOMAINE/build/assets/<fichier>.css   -> Content-Encoding: br ou gzip, Cache-Control: public, max-age=31536000, immutable
curl -sI https://DOMAINE/images/ganho/photo-amitie.webp                              -> Cache-Control: public, max-age=2592000 (sans immutable)
curl -sI https://DOMAINE/manifest.webmanifest                                       -> Content-Type: application/manifest+json
```
**Service worker** : `/sw.js` est une route de l'application (pas un fichier statique) : il porte la version des assets compilés et change donc à chaque `npm run build` suivi d'un déploiement de `public/build`. Il ne met en cache que `/build/assets/` et `/images/ganho/` et la page publique `/hors-ligne`, jamais une page ; il est vidé à la déconnexion. Ne pas lui donner d'en-tête `Cache-Control` long. Après un déploiement, aucune purge manuelle n'est nécessaire.
**Lighthouse CI** : `npm ci` puis, avec un serveur de test (base locale ou de recette, jamais la production avec de vraies données) : `CHROME_PATH=... npx lhci autorun` (pages publiques, fichier `lighthouserc.json`) et `python scripts/lighthouse/connectes.py pair|admin` (écrans connectés, comptes synthétiques). Seuils : Performance, Bonnes pratiques et SEO > 90, Accessibilité > 95, LCP < 2 s, CLS < 0,05.
