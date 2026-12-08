# besypo-laravel

Refonte Laravel 13 / Livewire 4 de l'Observatoire BESYP (suivi des violences basées sur le genre). Documentation de cadrage : [docs/README.md](docs/README.md). Décisions du client et ADR : [docs/DECISIONS.md](docs/DECISIONS.md). **Phase 0 (socle et sécurité) réalisée** ; aucune donnée réelle de victime dans ce dépôt.

## Prérequis
PHP 8.3 (extensions `mbstring, openssl, pdo_mysql, intl, gd, zip, curl, fileinfo`), Composer 2, Node 24 (développement seulement), MySQL 8.

## Lancer en local
```
composer install
cp .env.example .env && php artisan key:generate        # .env n'est jamais committé
# créer une base MySQL locale vide (par exemple besypo_laravel) et renseigner DB_* dans .env
php artisan migrate
php artisan db:seed                                       # rôles/permissions + paramètres ; comptes de démo si APP_ENV=local
php artisan besypo:creer-super-admin                      # premier super administrateur (mot de passe saisi, masqué)
npm install --ignore-scripts && npm run build             # assets (public/build est commité : pas de Node en production)
php artisan serve --port=8101
```
Comptes de démonstration : créés uniquement si `APP_ENV=local` par `DemoSeeder`, mots de passe aléatoires affichés une seule fois dans la console.

## Qualité
```
php vendor/bin/pest                    # tests (Feature, Architecture)
php vendor/bin/pint --test             # style
php vendor/bin/phpstan analyse         # Larastan (niveau 5)
composer audit ; npm audit
```

## Structure
`app/Domain` (enums, règles pures), `app/Actions`, `app/Services`, `app/Livewire`, `app/Policies`, `app/Http` (middleware, contrôleurs minces), `resources/views/components/{layouts,layout,ui}`, `resources/css/app.css` (tokens du design system), `deploy/cpanel` (modèles d'hébergement), `docs/` (cadrage).
Déploiement cPanel : [docs/DEPLOIEMENT_CPANEL.md](docs/DEPLOIEMENT_CPANEL.md).
