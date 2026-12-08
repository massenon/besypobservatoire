# PRD : Product Requirements Document

Projet **besypo-laravel**. Version 1.0, 7 décembre 2026. Complète [BRS.md](BRS.md) (besoins, règles) ; les exigences techniques sont dans [SRS.md](SRS.md) et les écrans dans [FRS.md](FRS.md).

## Sommaire
1. [Vision](#1-vision)
2. [Personas](#2-personas)
3. [Parcours clés](#3-parcours-clés)
4. [Fonctionnalités priorisées (MoSCoW)](#4-fonctionnalités-priorisées-moscow)
5. [User stories et critères d'acceptation](#5-user-stories-et-critères-dacceptation)
6. [KPIs de succès](#6-kpis-de-succès)
7. [Hors périmètre](#7-hors-périmètre)
8. [Dépendances, hypothèses, questions](#8-dépendances-hypothèses-questions)
9. [Matrice de traçabilité](#9-matrice-de-traçabilité)

## 1. Vision

> Offrir aux pairs et aux administrateurs de BESYP un outil **sûr, rapide et simple** pour accompagner les victimes de violences et alimenter l'observatoire national, sans jamais mettre en danger les personnes dont les données sont confiées.

Principes produit :
1. **La sécurité est une fonctionnalité** : tout accès est authentifié, autorisé par rôle et par propriété, journalisé.
2. **Minimiser** : ne demander que ce qui sert l'accompagnement ou la statistique.
3. **Rapide et fluide** : navigation sans rechargement (`wire:navigate`), tables réactives paginées côté serveur, aucun chargement complet de table.
4. **Même identité que BESYP/Ganho** : tokens `refonte.css`, Montserrat, boutons pilule 48 px, rayon 28 px (voir `UI_UX_DESIGN_SYSTEM.md`).
5. **Rien ne se perd** : l'historique legacy est migré avec un rapport de parité.

## 2. Personas

### P1. Aïcha, administratrice de l'observatoire (admin)
- 38 ans, coordinatrice, utilise l'application chaque jour sur ordinateur.
- Veut : voir l'activité globale, valider les nouveaux pairs, produire le rapport mensuel, répondre aux demandes de droits, garantir que rien ne fuite.
- Frustrations legacy : exports cassés, pas de pagination, aucune traçabilité, rapports sans année.
- Critères de réussite : rapport mensuel en moins de 5 minutes, zéro accès hors périmètre.

### P2. Koffi, pair terrain (pair)
- 29 ans, intervenant communautaire, utilise surtout son téléphone, connexion parfois lente.
- Veut : enregistrer rapidement une victime et un cas après un entretien, ajouter un suivi, retrouver « ses » dossiers, rester discret.
- Frustrations legacy : formulaire de cas dupliqué en deux modes, rechargements constants, risques de fuite.
- Critères de réussite : déclarer un cas en moins de 3 minutes sur mobile ; ne voir que ses dossiers.

### P3. Mariam, bénéficiaire (victime), indirecte
- Ne se connecte pas (v1). Attend que ses informations soient protégées, que son consentement soit respecté, qu'elle puisse demander l'accès ou l'effacement via BESYP.

### P4. Visiteur
- Arrive sur la page de connexion ou lit les mentions légales. Doit comprendre qu'il s'agit d'un espace réservé et trouver le site vitrine.

### P5. Équipe technique de BESYP (exploitant)
- Déploie, sauvegarde, surveille, restaure. Veut une procédure claire, des journaux utiles et aucun secret dans le dépôt.

## 3. Parcours clés

| ID | Parcours | Acteur | Étapes résumées |
|---|---|---|---|
| PC-01 | Première connexion et 2FA | admin, pair | Invitation e-mail → définition du mot de passe → engagement de confidentialité → activation 2FA → tableau de bord |
| PC-02 | Demande d'accès pair | visiteur → admin | Demande (formulaire protégé anti-robot, sans compte actif) → file « en attente » → approbation admin → e-mail d'invitation |
| PC-03 | Déclarer un cas (nouvelle victime) | pair | Nouveau cas → recherche de doublon → fiche victime + consentement → catégorie, violence, service, récit → enregistrement → numéro de cas affiché |
| PC-04 | Déclarer un cas (victime existante) | pair | Nouveau cas → sélection d'une de ses victimes → même suite (sans ressaisie) |
| PC-05 | Suivre un cas | pair | Mes cas → fiche → onglet Suivi → ajouter un suivi → changer le statut → clôture |
| PC-06 | Superviser | admin | Tableau de bord → cas non suivis depuis N jours → ouvrir → message au pair / réaffecter |
| PC-07 | Rapport mensuel | admin | Rapports → période → filtre → aperçu → export Excel/PDF (journalisé) |
| PC-08 | Droit d'accès/effacement | admin | Enregistrer la demande → identifier la fiche → exporter ou anonymiser → clore avec preuve |
| PC-09 | Réinitialiser son mot de passe | admin, pair | « Mot de passe oublié » → e-mail → lien à usage unique (60 min) → nouveau mot de passe |
| PC-10 | Importer l'historique | exploitant | Dump fourni → commande dry-run → rapport de parité → import → validation |

## 4. Fonctionnalités priorisées (MoSCoW)

| ID | Fonctionnalité | Priorité | Phase | Exigences |
|---|---|---|---|---|
| F-01 | Connexion unique, rôles, 2FA, reset sécurisé, throttle | Must | 1 | EX-AUT-01 à 06 |
| F-02 | Gestion des comptes (invitation, approbation, suspension) | Must | 1, 3 | EX-AUT-02, EX-PAI-01 |
| F-03 | Référentiels (catégories, types de violence, types de service) | Must | 2 | EX-REF-01 à 04 |
| F-04 | Gestion des pairs (CRUD, réaffectation) | Must | 3 | EX-PAI-01 à 05 |
| F-05 | Gestion des victimes (fiche, consentement, pièces jointes) | Must | 4 | EX-VIC-01 à 08 |
| F-06 | Cas et suivi (numéro unique, statut, historique) | Must | 5 | EX-CAS-01 à 08 |
| F-07 | Policies, journal d'activité et d'accès | Must | 0, 5 | EX-JRN-01 à 04 |
| F-08 | Rapports (6 rapports legacy) et exports serveur | Must | 7 | EX-RAP-01 à 08 |
| F-09 | Import des données legacy, parité, anonymisation | Must | 10 | EX-IMP-01 à 08 |
| F-10 | Tableau de bord KPIs par rôle | Should | 8 | EX-DSH-01 à 04 |
| F-11 | Messagerie interne (chat) | Should | 6 | EX-CHT-01 à 05 |
| F-12 | Notifications (in-app + e-mail minimal) | Should | 6 | EX-NTF-01 à 04 |
| F-13 | Paramètres système | Should | 3, 9 | EX-PAR-01 à 04 |
| F-14 | PWA, SEO, performance | Should | 9 | EX-PWA-01 à 04, NFRS |
| F-15 | Droits des personnes, rétention, registre | Should | 11 | EX-CNF-01 à 04 |
| F-16 | Recherche globale (clavier « / ») | Could | 8 | EX-DSH-05 |
| F-17 | ~~Mode nuit~~ **Abandonné** (décision client 2026-12-07) | n/a | n/a | DECISIONS D-01 |
| F-18 | Statistiques cartographiques (régions) | Could | post-v1 | — |
| F-19 | Notifications push Web | Could | post-v1 | — |
| F-20 | Portail victime | Won't (v1) | — | Q-02 |
| F-21 | SMS, applications natives, interconnexions | Won't (v1) | — | — |

## 5. User stories et critères d'acceptation

Format : « En tant que … je veux … afin de … ». Les critères sont écrits en Given/When/Then abrégé (**Étant donné / Quand / Alors**). Chaque US est testée (voir [PLAN_DE_TESTS.md](PLAN_DE_TESTS.md)).

### Authentification et comptes
- **US-001** En tant que pair, je veux me connecter avec mon e-mail et mon mot de passe afin d'accéder à mon espace.
  - Étant donné un compte actif, quand je saisis des identifiants corrects, alors je suis redirigé vers mon tableau de bord après régénération de session.
  - Quand les identifiants sont faux ou le compte inconnu, alors le message est identique (« Identifiants incorrects ») et la tentative est comptée.
  - Après 5 échecs, la connexion est bloquée temporairement avec message clair.
- **US-002** En tant qu'admin, je veux que la 2FA soit obligatoire afin de protéger les données.
  - Un admin sans 2FA est forcé de l'activer avant toute autre page ; les codes de récupération sont affichés une fois.
- **US-003** En tant qu'utilisateur, je veux réinitialiser mon mot de passe par e-mail afin de récupérer mon accès.
  - Le message de confirmation est identique si l'e-mail existe ou non ; le lien expire en 60 min et ne sert qu'une fois.
- **US-004** En tant qu'admin, je veux inviter ou approuver un pair afin de maîtriser les accès.
  - Un compte en attente ne peut pas se connecter ; l'approbation envoie une invitation ; l'action est journalisée.
- **US-005** En tant que visiteur, je veux demander un accès pair afin d'être évalué par BESYP.
  - La demande n'ouvre aucun accès ; elle apparaît dans la file admin ; anti-robot et limitation de débit.

### Référentiels
- **US-010** En tant qu'admin, je veux gérer catégories, types de violence et types de service afin d'adapter l'observatoire.
  - Unicité du libellé ; désactivation plutôt que suppression si utilisé ; chaque modification journalisée.

### Pairs
- **US-020** En tant qu'admin, je veux créer, modifier, suspendre, archiver un pair afin de gérer l'équipe.
- **US-021** En tant qu'admin, je veux réaffecter les victimes et cas d'un pair afin de pouvoir le suspendre ou l'archiver.
  - L'archivage est refusé tant qu'il reste des cas non clos qui lui sont affectés ; message listant le nombre.

### Victimes
- **US-030** En tant que pair, je veux enregistrer une victime avec son consentement afin de commencer un accompagnement.
  - Sans consentement coché, l'enregistrement est refusé avec message clair ; avec consentement, date/version/auteur sont stockés.
- **US-031** En tant que pair, je veux voir uniquement mes victimes afin de respecter la confidentialité.
  - L'URL d'une victime d'un autre pair renvoie 404 (pas 403) ; test automatisé.
- **US-032** En tant qu'admin, je veux consulter toute victime ; chaque consultation est journalisée.
- **US-033** En tant que pair, je veux joindre un document ou une photo de façon privée.
  - Fichier refusé si type/taille non conformes ; non accessible par URL directe sans autorisation.

### Cas et suivi
- **US-040** En tant que pair, je veux déclarer un cas pour une nouvelle ou une victime existante afin de lancer le suivi.
  - Numéro `CAS-AAAA-NNNNN` unique généré ; création victime + cas atomique ; confirmation Swal avec le numéro.
- **US-041** En tant que pair, je veux ajouter un suivi (qualification, action, suivi) afin de tracer l'accompagnement.
  - Suivi horodaté et signé, non modifiable ; apparaît dans la chronologie.
- **US-042** En tant que pair/admin, je veux changer le statut d'un cas selon les transitions autorisées.
  - Une transition interdite est refusée avec message ; chaque transition journalisée.
- **US-043** En tant qu'admin, je veux filtrer les cas par statut, pair, catégorie, violence, période afin de superviser.
  - Table paginée côté serveur, tri, recherche ; moins de 500 ms pour 10 000 cas (voir NFRS).
- **US-044** En tant qu'admin, je veux supprimer logiquement un cas avec motif.
  - Motif obligatoire ; cas masqué des listes ; purge définitive uniquement par rétention.

### Chat et notifications
- **US-050** En tant que pair, je veux échanger avec un admin sur un cas afin d'obtenir de l'aide.
  - Seuls les participants voient la conversation ; messages chiffrés ; accusé de lecture.
- **US-051** En tant qu'utilisateur, je veux être notifié d'un nouveau message ou d'une affectation sans fuite de données par e-mail.

### Rapports et tableau de bord
- **US-060** En tant qu'admin, je veux les 6 rapports du legacy avec année et filtres afin de produire les chiffres de l'observatoire.
  - Les chiffres correspondent au legacy sur le jeu migré (hors écarts documentés).
- **US-061** En tant qu'admin, je veux exporter en Excel/CSV/PDF afin de partager les chiffres.
  - Export serveur, journalisé, avec confirmation du mot de passe.
- **US-062** En tant que pair, je veux exporter mes propres données uniquement.
- **US-063** En tant qu'utilisateur, je veux un tableau de bord avec mes KPIs.
  - Compteurs corrects et cohérents avec les listes ; chargement < 2 s.

### Paramètres, journal, conformité
- **US-070** En tant qu'admin, je veux régler les informations de l'organisation (nom, logo, contact, durée de session, seuil de confidentialité).
- **US-071** En tant qu'admin, je veux consulter le journal d'activité global avec filtres (auteur, objet, date).
- **US-072** En tant qu'admin, je veux traiter une demande de droit (accès, rectification, effacement) avec preuve.
- **US-073** En tant qu'exploitant, je veux une commande de rétention (dry-run puis exécution) qui anonymise les dossiers expirés.

### PWA et SEO
- **US-080** En tant qu'utilisateur mobile, je veux installer l'application et la retrouver rapidement.
  - Manifest valide, icônes PNG, aucune page privée mise en cache.
- **US-081** En tant que BESYP, je veux que seules les pages publiques soient indexables.
  - `noindex` + `X-Robots-Tag` sur toutes les zones privées ; `robots.txt` et sitemap des pages publiques.

### Import
- **US-090** En tant qu'exploitant, je veux importer le dump legacy sans doublon à chaque relance, avec un rapport de parité.
  - Relancer deux fois donne le même état ; rapport des écarts ; anonymisation obligatoire hors production.

## 6. KPIs de succès

| KPI | Cible | Mesure |
|---|---|---|
| Vulnérabilités critiques/élevées à la recette | 0 | Revue de sécurité, tests TS-01 à TS-12 |
| Parité des rapports avec le legacy | 100 % des totaux ou écart expliqué | Test de parité |
| Parité d'import (lignes importées + anomalies = lignes sources) | 100 % | Rapport d'import |
| Chargement des pages (LCP, réseau 4G simulé) | < 2 s | Lighthouse CI |
| Score Lighthouse (Performance, Accessibilité, SEO, Bonnes pratiques) | > 90 | Lighthouse CI |
| Temps de déclaration d'un cas (mobile) | < 3 min | UAT chronométré |
| Temps de production du rapport mensuel | < 5 min | UAT |
| Couverture de tests (code applicatif) | > 80 % global, 100 % des Policies | Pest/PHPUnit |
| Adoption pairs actifs / pairs invités après 1 mois | > 80 % | Journal d'activité |
| Satisfaction UAT (note moyenne 1 à 5) | ≥ 4 | Questionnaire |
| Cas sans suivi depuis 30 jours | Suivi mensuel, tendance à la baisse | Tableau de bord |
| Demandes de droits traitées < 30 jours | 100 % | Module droits |

## 7. Hors périmètre

Voir [BRS.md](BRS.md) §5.2 : portail victime, SMS, push Web, application native, cartographie, interconnexion externe, publication GitHub avant recette. Le site vitrine reste dans `besyp-site`. Le dossier legacy reste en lecture seule et n'est pas modifié.

## 8. Dépendances, hypothèses, questions

- Dépendances : dump legacy (Q-01), SMTP opérationnel (R-06), validation juridique des textes de consentement et de rétention (Q-06, Q-12), choix d'hébergement (Q-09).
- Questions ouvertes : voir [BRS.md](BRS.md) §11 (Q-01 à Q-12).

## 9. Matrice de traçabilité

| Fonctionnalité / US | Besoin BM | Règle RG | Audit |
|---|---|---|---|
| F-01 / US-001..003 | BM-001, BM-002 | RG-003, RG-006 à RG-008 | SEC-C2, SEC-C3, SEC-E3, ARC-S2, ARC-S8 |
| F-02 / US-004, US-005 | BM-003 | RG-001, RG-002 | SEC-C3, SEC-M7, ARC-S4 |
| F-03 / US-010 | BM-004 | RG-010, RG-011 | ARC §3.2 |
| F-04 / US-020, US-021 | BM-003 | RG-013 | ARC §3.2 (orphelins) |
| F-05 / US-030..033 | BM-005, BM-008 | RG-004, RG-014 à RG-016, RG-026 | SEC-C4, SEC-E4, SEC-E5, SEC-M5 |
| F-06 / US-040..044 | BM-006, BM-007 | RG-020 à RG-025 | ARC §3.3, SEC-C1 |
| F-07 / US-071 | BM-013 | RG-040 | SEC-M4 |
| F-08 / US-060..062 | BM-011 | RG-033, RG-034 | ARC §3.2 |
| F-09 / US-090 | BM-017 | RG-043 | ARC §2.3 |
| F-10 / US-063 | BM-012 | — | ARC §3.2-3.3 |
| F-11, F-12 / US-050, US-051 | BM-009, BM-010 | RG-030 à RG-032 | SEC-M6 |
| F-13 / US-070 | BM-014 | — | ARC §3.2 |
| F-14 / US-080, US-081 | BM-015 | RG-045 | FSE-S1 à S10, FSE-A, FSE-P, SEC-M8 |
| F-15 / US-072, US-073 | BM-016 | RG-041, RG-042 | SEC-M5 |
