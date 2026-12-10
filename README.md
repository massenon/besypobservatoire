# BESYPO Observatoire

[![BESYPO Observatoire : suivre les cas, protéger les données](docs/social-preview.png)](docs/README.md)

**Application web de l'Observatoire BESYP (Bénin) : le suivi confidentiel des cas de violences basées sur le genre par les administrateurs et les pairs éducateurs de l'association, avec rapports, messagerie interne et tableau de bord, construite avec Laravel 13 et Livewire 4.**

## Le projet

BESYP (Bénin Synergies PLUS) accompagne des personnes victimes de violences, notamment des personnes LGBTQ. Ses pairs éducateurs recueillent et suivent ces situations. BESYPO Observatoire est la refonte complète de l'ancien outil interne : un observatoire national où chaque cas, chaque victime et chaque suivi sont consignés dans un espace réservé, avec des règles de confidentialité strictes. Le site public se limite à une page d'accueil, une page de connexion et une demande d'accès ; tout le reste exige un compte.

Le projet est en cours de recette. Les données réelles de l'ancien outil ne sont pas encore importées (la chaîne d'import est écrite et testée sur des jeux synthétiques), et les textes légaux restent à faire valider par le client. Aucune donnée de victime n'est stockée dans ce dépôt.

- **577 tests automatisés** (Pest), dont 9 tests d'architecture et 1 test de parité avec les rapports de l'ancien outil
- **12 phases** de réalisation (de la phase 0 à la phase 11), les phases 0 à 9 livrées, plus un passage qualité complet avant publication
- **3 rôles** : super administrateur, administrateur, pair éducateur
- **8 statuts de cas** (ouvert, en attente, en cours, transmis, orienté, perdu de vue, abandonné, clos) et 3 niveaux de priorité
- **6 types de rapports** exportables en **3 formats** (XLSX, CSV, PDF)
- **3 types de conversations** : internes, liées à un cas, archives
- **24 migrations** et **21 énumérations** métier

## Fonctionnalités

### Espace pair éducateur

- Tableau de bord personnel : indicateurs clés, cas à relancer, messages non lus
- Fiches victimes et fiches cas, avec suivi chronologique, pièces jointes et statuts encadrés par des règles de transition
- Recherche globale par raccourci clavier, listes filtrables et triables côté serveur
- Profil, photo, préférences de notification

### Administration

- Gestion des pairs : invitation, validation des demandes d'accès, suspension, réinitialisation de la double authentification
- Référentiels (types de violences, catégories, services) administrables sans toucher au code
- Traitement des demandes de droits des personnes (accès, rectification, effacement, opposition)
- Paramètres : conformité, courriel, maintenance
- Tableau de bord global avec indicateurs sur l'ensemble de l'observatoire

### Rapports et exports

- Six rapports : général, par mois et par sexe, par pair, par type de violence, par catégorie, par service
- Exports XLSX, CSV et PDF, limités selon le rôle, avec refus explicite des demandes hors périmètre

### Messagerie interne

- Conversations entre membres de l'équipe et conversations rattachées à un cas
- Masquage de messages par un administrateur, archives conservées, actualisation sans rechargement

### Notifications

- Cloche de notifications et centre de notifications
- Préférences par type d'événement

### Application installable (PWA)

- Manifeste, icônes et service worker limité aux ressources publiques versionnées
- Page hors connexion qui ne contient aucune donnée personnelle
- Aucun dossier n'est conservé sur l'appareil, par choix de sécurité

### Sécurité et vie privée

- Chiffrement des champs sensibles, double authentification des administrateurs, journal d'activité, rôles et politiques d'accès (voir la section dédiée)

## Technologies

| Couche | Choix |
|---|---|
| Langage et framework | PHP 8.3, Laravel 13 |
| Interface réactive | Livewire 4, Alpine.js |
| Style et build | Tailwind CSS 4, Vite 8, design system Ganho (jetons `--gn-*`) |
| Authentification | Laravel Fortify, double authentification (TOTP) |
| Rôles et permissions | spatie/laravel-permission |
| Journal d'activité | spatie/laravel-activitylog |
| Exports | openspout (XLSX, CSV), barryvdh/laravel-dompdf (PDF) |
| Graphiques et dialogues | Chart.js, SweetAlert2, chargés à la demande |
| Base de données | MySQL 8 |
| Tests et qualité | Pest 4, Larastan (niveau 8), Pint, axe-core, Lighthouse, Playwright |
| Hébergement visé | mutualisé cPanel, sans Node en production (assets compilés versionnés) |

## Sécurité et vie privée

- **Chiffrement au repos** des champs sensibles : identité, coordonnées, date de naissance, orientation sexuelle, identité de genre, récits, suivis, messages, noms des pièces jointes.
- **Double authentification obligatoire** pour les administrateurs : sans elle, ils ne peuvent qu'activer la double authentification.
- **Contrôle d'accès** par rôles et politiques ; un pair ne voit que son périmètre.
- **Journalisation** des événements de sécurité et des actions sensibles.
- **Minimisation** : aucune ressource tierce chargée, aucune page privée mise en cache par le service worker ou indexée (`noindex`), pièces jointes servies uniquement après contrôle d'accès, fichiers filtrés par type réel.
- **Revue avant publication** : audit des dépendances sans alerte, analyse de tout l'historique du dépôt sans secret ni donnée réelle, affectation de masse impossible sur les modèles.

## Qualité mesurée

Mesures Lighthouse 12.8 (Chrome en émulation mobile, médiane de plusieurs exécutions) sur une base locale avec jeu de données synthétique, relevées lors de la phase 9. Elles sont consignées dans [le plan d'implémentation](docs/PLAN_IMPLEMENTATION.md).

| Page | Performance | Accessibilité | Bonnes pratiques | SEO | LCP |
|---|---|---|---|---|---|
| Accueil (mobile) | 92 | 100 | 81 | 100 | 0,88 s |
| Connexion | 99 | 100 | 81 | 58 (`noindex` voulu) | 0,74 s |
| Hors connexion | 100 | 100 | non relevé | non relevé | 0,63 s |
| Tableau de bord du pair | 96 | 100 | 81 | non relevé | 0,88 s |

Le score « Bonnes pratiques » de 81 vient d'un seul audit (`deprecations`), dû à une API obsolète embarquée par Alpine dans Livewire 4 ; il est documenté dans les [décisions](docs/DECISIONS.md) (D-77). Le décalage de mise en page (CLS) est de 0 sur ces pages.

Autres contrôles : 577 tests, Pint et Larastan niveau 8 sans erreur, parcours navigateur complet avant publication (public, pair, administrateur, super administrateur) à 4 largeurs avec axe-core WCAG 2.2 A et AA, sans violation, sans lien cassé ni débordement.

Limites connues : Lighthouse n'a pas pu être mesuré sur les écrans connectés autres que le tableau de bord du pair, et les mesures sont à refaire sur l'hébergement de production.

## Documentation

- [Index de la documentation](docs/README.md)
- [BRS : besoins métier et règles de gestion](docs/BRS.md)
- [PRD : produit, parcours et priorités](docs/PRD.md)
- [SRS : exigences et architecture](docs/SRS.md)
- [FRS : spécifications écran par écran](docs/FRS.md)
- [NFRS : performance, sécurité, accessibilité](docs/NFRS.md)
- [Base de données et migration de l'existant](docs/BASE_DE_DONNEES.md)
- [Plan d'implémentation et résultats par phase](docs/PLAN_IMPLEMENTATION.md)
- [Plan de tests](docs/PLAN_DE_TESTS.md)
- [Standards de développement](docs/STANDARDS_DEVELOPPEMENT.md)
- [Décisions du client et décisions d'architecture](docs/DECISIONS.md)
- [Proposition pour les victimes mineures](docs/PROPOSITION_MINEURS.md)
- [Déploiement sur cPanel](docs/DEPLOIEMENT_CPANEL.md)
- [Rôles et permissions](docs/instructions/ROLES_ET_PERMISSIONS.md) et [design system](docs/instructions/UI_UX_DESIGN_SYSTEM.md)

---

Projet personnel · BESYPO Observatoire · Bénin
