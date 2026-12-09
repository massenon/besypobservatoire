# BRS : Business Requirements Specification

Projet **besypo-laravel** : refonte Laravel de l'application legacy « EYA – BESYPO Observatoire National ».
Version 1.0 (cadrage), 7 décembre 2026. Statut : à valider par le client (BESYP).

## Sommaire
1. [Objet et sources](#1-objet-et-sources)
2. [Contexte](#2-contexte)
3. [Acteurs](#3-acteurs)
4. [Objectifs métier](#4-objectifs-métier)
5. [Périmètre](#5-périmètre)
6. [Besoins métier (BM-)](#6-besoins-métier-bm-)
7. [Règles de gestion (RG-)](#7-règles-de-gestion-rg-)
8. [Contraintes légales et conformité](#8-contraintes-légales-et-conformité)
9. [Contraintes techniques et décisions client](#9-contraintes-techniques-et-décisions-client)
10. [Risques](#10-risques)
11. [Hypothèses et questions ouvertes](#11-hypothèses-et-questions-ouvertes)
12. [Matrice de traçabilité vers l'audit](#12-matrice-de-traçabilité-vers-laudit)

Conventions d'identifiants : voir [README.md](README.md). Les constats d'audit sont cités par leur code (`SEC-C1`, `ARC-S3`, `FSE-A1`…) ; les trois rapports d'audit sont la source de vérité du cadrage.

---

## 1. Objet et sources

Ce document décrit **ce que l'organisation attend** de la nouvelle application, indépendamment de la technique. Les exigences logicielles sont dans [SRS.md](SRS.md), les spécifications écran par écran dans [FRS.md](FRS.md).

Sources :
- Audit d'architecture, audit de sécurité et de dette technique, audit front/SEO/accessibilité de l'application legacy (dossier `C:\Projects\sighcnt\besypo`, lecture seule, analyse statique).
- Lecture du code legacy pour les points structurants (rapports `admin/rapport*.php`, valeurs `type_service` dans `pair/partials/new_victime.php`, formulaire de cas `pair/add_cas.php`).
- Design system cible : `C:\Projects\ganho\besyp-refonte` (`assets/css/refonte.css`) et `C:\Projects\ganho\besyp-site`.

Limite connue : **aucun dump SQL n'est disponible**. Le modèle de données legacy est déduit du code ; les types réels et les valeurs des référentiels devront être confirmés à la réception du dump (voir [BASE_DE_DONNEES.md](BASE_DE_DONNEES.md) §9).

## 2. Contexte

BESYP (Bénin Synergies PLUS) pilote un **observatoire national** de suivi de victimes et de cas de violences, notamment à l'encontre de personnes LGBTQ. L'application legacy « EYA » permet à des **pairs** (intervenants communautaires) de déclarer des victimes et des cas, et à des **administrateurs** de superviser, produire des rapports et échanger avec les victimes.

Constat de l'audit : l'application legacy est un PHP procédural sans framework, sans test, avec des failles critiques (suppressions anonymes `SEC-C1`, prise de contrôle de compte par « mot de passe oublié » `SEC-C2`, inscription publique donnant accès à l'administration `SEC-C3`, lecture de tous les cas par tout pair `SEC-C4`, journaux et configuration lisibles par URL `SEC-C5`). Les données concernées (identité, coordonnées, nature de la violence, récit) sont **extrêmement sensibles** et exposent les personnes à un risque physique en cas de fuite. La recommandation de l'audit est de ne pas remettre l'ancienne version en ligne et de reconstruire.

Décisions déjà prises par le client (non remises en cause ici) :
1. Nouvelle architecture de base de données optimale (le schéma legacy n'est pas conservé) ; les données existantes sont migrées par seeders et commande d'import.
2. Les dépôts GitHub sont traités à la fin, quand l'implémentation est 100 % fonctionnelle.
3. Stack cible : PHP 8.3, Laravel (version du squelette : 13.x), Livewire 4 avec `wire:navigate`, Alpine.js, Tailwind, Vite, MySQL 8, SweetAlert2, Fortify avec 2FA, spatie/laravel-permission, spatie/laravel-activitylog, Policies, Form Requests, stockage privé, chiffrement des champs sensibles, tests Pest/PHPUnit.

## 3. Acteurs

| Acteur | Description | Accès à l'application | Remarques |
|---|---|---|---|
| **Administrateur** (admin) | Personnel de BESYP en charge de la supervision : gère pairs, référentiels, paramètres, rapports, droits des personnes. | Oui, 2FA obligatoire. Vision globale. | Comptes créés uniquement par un admin existant ou par commande d'installation (RG-001). |
| **Pair** | Intervenant communautaire formé qui accueille les victimes, déclare victimes et cas, rédige des suivis. | Oui, après approbation. Périmètre limité à ses propres victimes et cas (RG-004). | Remplace les rôles `pair` et `guest` du legacy (`type_admin`). |
| **Victime / bénéficiaire** | Personne ayant subi une violence, suivie par un pair. | **Pas d'accès direct en version 1** (hypothèse, question Q-02). Le legacy créait un compte `users` avec `sms_code` sans écran d'accès. | Sujet de données : exerce ses droits via BESYP (RG-019). Ne jamais exposer ses données publiquement. |
| **Visiteur** | Personne non authentifiée. | Pages publiques minimales : connexion, mentions légales, confidentialité, cookies, 404/500, lien vers le site vitrine. | Aucune inscription publique (RG-001). Pages privées en `noindex` (voir [NFRS.md](NFRS.md)). |
| Système | Tâches planifiées (rétention, sauvegardes, notifications). | N/A | Identité technique dans le journal d'activité. |

Le rôle `guest` du legacy (liste `admin/list_guest.php`) n'est jamais créé par le code : il est supprimé du modèle cible (Q-03).

## 4. Objectifs métier

| ID | Objectif | Indicateur de réussite |
|---|---|---|
| OBJ-1 | Protéger les victimes : aucune fuite, aucun accès non autorisé. | 0 constat critique ou élevé à la recette de sécurité ; aucun accès hors périmètre dans les tests. |
| OBJ-2 | Fiabiliser le suivi des cas de bout en bout (déclaration, suivi, clôture). | 100 % des cas avec numéro unique, statut, historique de suivi horodaté. |
| OBJ-3 | Fournir des chiffres fiables à l'observatoire (rapports par mois, sexe, pair, type de violence, catégorie, type de service). | Parité des rapports avec le legacy sur le jeu de données migré (voir [PLAN_DE_TESTS.md](PLAN_DE_TESTS.md) §8). |
| OBJ-4 | Se conformer à la loi béninoise sur les données personnelles et au RGPD. | Registre des traitements, consentement tracé, rétention appliquée, droits des personnes outillés. |
| OBJ-5 | Offrir une expérience rapide, accessible et cohérente avec l'identité BESYP/Ganho. | Chargement < 2 s, Lighthouse > 90, WCAG 2.2 AA (voir [NFRS.md](NFRS.md)). |
| OBJ-6 | Reprendre sans perte l'historique existant. | Rapport de parité d'import sans écart non justifié. |

## 5. Périmètre

### 5.1 Dans le périmètre
- Authentification sécurisée, 2FA, réinitialisation par e-mail, gestion de profil.
- Référentiels : catégories de cas, types de violence, types de service.
- Gestion des pairs (création, approbation, suspension, réaffectation).
- Gestion des victimes (fiche, consentement, pièces jointes, photo privée).
- Cas et suivi (déclaration, statut, suivis, historique).
- Messagerie interne (chat) et notifications.
- Rapports et exports serveur (Excel/CSV/PDF), tableau de bord KPIs.
- Paramètres système, journal d'activité et d'accès.
- PWA (installable, hors-ligne limité aux assets), SEO des pages publiques, performance.
- Import des données legacy (commande, mapping, parité, anonymisation hors production).
- Outils de conformité : consentement, rétention, droits des personnes, registre.

### 5.2 Hors périmètre (version 1)
- Accès direct des victimes à l'application (Q-02).
- Application mobile native (la PWA suffit ; une TWA pourra être régénérée plus tard, `ARC` §4 `base.apk`).
- Envoi de SMS, notifications push Web (prévu en évolution, non implémenté dans le legacy).
- Paiement, dons, site vitrine (couvert par `besyp-site`).
- Interopérabilité avec des systèmes d'État ou d'ONG partenaires.
- Mise en ligne sur GitHub avant la recette complète (décision client).

## 6. Besoins métier (BM-)

| ID | Besoin | Acteur | Priorité | Audit lié |
|---|---|---|---|---|
| BM-001 | Se connecter de façon sûre, avec un seul point d'entrée et une distinction nette des rôles. | admin, pair | Must | SEC-C3, SEC-E3, ARC-S3, ARC-S8 |
| BM-002 | Récupérer son mot de passe par e-mail sans risque de prise de contrôle. | admin, pair | Must | SEC-C2, ARC-S2 |
| BM-003 | Contrôler qui obtient un compte (approbation, suspension, archivage). | admin | Must | SEC-C3, SEC-M7, ARC-S4 |
| BM-004 | Maintenir les listes de catégories, types de violence et types de service sans risquer de casser l'historique. | admin | Must | ARC-S1, SEC-C1 |
| BM-005 | Enregistrer une victime avec son consentement explicite et tracé. | pair, admin | Must | SEC-M5, FSE-A3 |
| BM-006 | Déclarer un cas (nouvelle victime ou victime existante), obtenir un numéro unique. | pair | Must | ARC §3.3 (numéro non unique, consentement inversé) |
| BM-007 | Suivre un cas dans le temps (qualification, action, suivi) et le clore. | pair, admin | Must | ARC §3.2 (pas de statut de cas) |
| BM-008 | Ne voir que ses propres victimes et cas (pair) ; tout voir (admin). | pair, admin | Must | SEC-C4, SEC-E4, ARC-S5 |
| BM-009 | Échanger de manière confidentielle avec les autres intervenants autour d'un cas. | admin, pair | Should | SEC-M6, ARC §3.2 chat |
| BM-010 | Être notifié des événements utiles (nouvelle affectation, nouveau message, cas à relancer). | admin, pair | Should | — |
| BM-011 | Produire des rapports d'observatoire fiables et les exporter. | admin (pair : ses données) | Must | ARC §3.2 rapports/exports, SEC-E4 |
| BM-012 | Disposer d'un tableau de bord chiffré (KPIs) par rôle. | admin, pair | Should | ARC §3.2-3.3 |
| BM-013 | Retrouver qui a fait quoi et qui a consulté quoi. | admin | Must | SEC-M4, SEC-M5 |
| BM-014 | Régler l'identité de l'organisation et les paramètres de l'application. | admin | Should | ARC §3.2 paramètres |
| BM-015 | Utiliser l'application comme une application installable, rapide, en français. | tous | Should | FSE-S10, FSE-A9 |
| BM-016 | Respecter la vie privée : minimisation, rétention, droits d'accès et d'effacement. | admin | Must | SEC-M5 |
| BM-017 | Conserver l'historique existant après la refonte. | admin | Must | OBJ-6 |
| BM-018 | Image de marque cohérente avec BESYP/Ganho. | tous | Should | FSE §5 |

## 7. Règles de gestion (RG-)

Les règles ci-dessous sont normatives. Chaque règle est implémentée dans une classe identifiable (Policy, Action, Form Request, contrainte BD) et couverte par au moins un test (voir [PLAN_DE_TESTS.md](PLAN_DE_TESTS.md)). Le détail des états et messages est dans [FRS.md](FRS.md).

### 7.1 Comptes et accès
| ID | Règle | Origine |
|---|---|---|
| RG-001 | Aucune inscription publique n'ouvre l'accès à l'application. Les comptes admin sont créés par un admin ou par la commande d'installation ; les comptes pair par un admin (invitation) ou via une demande soumise à approbation. | SEC-C3, SEC-M7 |
| RG-002 | Statuts de compte : `en_attente`, `actif`, `suspendu`, `archive`. Seul `actif` peut se connecter. Le champ « en ligne » du legacy est remplacé par `last_seen_at`. | ARC §2.1 (`status`) |
| RG-003 | L'authentification à deux facteurs (TOTP) est obligatoire pour les admins et fortement recommandée pour les pairs (activable en paramètre). | SEC-E3 |
| RG-004 | Un pair accède uniquement aux victimes dont il est le référent et aux cas dont il est le responsable ; un admin accède à tout. Le contrôle est porté par les Policies et le scoping des requêtes, jamais par un paramètre d'URL. | SEC-C4, SEC-E4 |
| RG-005 | Les identifiants exposés dans les URL sont des ULID/UUID non devinables. | SEC-C4 |
| RG-006 | Mot de passe : 12 caractères minimum, non compromis (vérification de fuite), différent de l'identifiant. Verrouillage temporaire après 5 échecs, limitation par IP et par compte. | SEC-E3 |
| RG-007 | Session : régénération à la connexion, expiration après inactivité (admin 15 min, pair 30 min, paramétrable), ré-authentification (mot de passe) pour les actions sensibles (export, suppression, changement de rôle). | SEC-E3 |
| RG-008 | Réinitialisation de mot de passe : jeton aléatoire haché, usage unique, expiration 60 min, réponse identique que le compte existe ou non. | SEC-C2 |

### 7.2 Référentiels, pairs, victimes
| ID | Règle | Origine |
|---|---|---|
| RG-010 | Un libellé de référentiel est unique (contrainte en base, pas seulement applicative). Un élément utilisé par au moins un cas ne peut pas être supprimé : il est désactivé. | ARC §3.2 (unicité appli, suppression d'un type référencé) |
| RG-011 | Types de service initiaux : « Informations utiles », « Écoute et conseils », « Consultations » (valeurs legacy : `Information Utiles`, `Ecoute et Conseils`, `Consultations`). Un cas peut en combiner plusieurs (les cases à cocher du legacy suggèrent le choix multiple mais une seule valeur était postée). | ARC §2.1, §3.3 |
| RG-012 | E-mail et téléphone d'un pair sont uniques. Pour une victime, un doublon potentiel (même e-mail ou téléphone, comparés par empreinte) déclenche un avertissement, pas un blocage. | ARC §3.1 ; SEC-M7 |
| RG-013 | Suppression d'un pair impossible s'il est référent d'une victime ou responsable d'un cas non clos ; réaffectation préalable obligatoire. Les orphelins du legacy (`profile.id_pair` sans pair) sont rattachés à un compte « Non affecté » géré par les admins. | ARC §3.2 (orphelins) |
| RG-014 | Une victime est identifiée par un code anonyme généré (`VIC-AAAA-NNNNN`). L'affichage des listes pour un pair n'expose que le minimum nécessaire. | SEC-E4 |
| RG-015 | **Consentement obligatoire** : aucune victime ni cas ne peut être enregistré sans consentement explicite (case non pré-cochée) ; sont tracés la date, la version du texte, la finalité, la personne qui l'a recueilli. Le test inversé du legacy n'est pas repris. | SEC-M5, FSE-A3, ARC §3.3 |
| RG-016 | Données d'orientation sexuelle et d'identité de genre : non collectées par défaut ; si l'observatoire en a besoin, champ optionnel chiffré à finalité statistique (Q-05). | SEC-E4 (minimisation) |

### 7.3 Cas et suivi
| ID | Règle | Origine |
|---|---|---|
| RG-020 | Numéro de cas unique `CAS-AAAA-NNNNN`, généré côté serveur dans une transaction (séquence par année), contrainte d'unicité en base. | ARC §3.3 (`number_cas` aléatoire non unique) |
| RG-021 | Un cas exige : victime, catégorie active, type de violence actif, au moins un type de service, date des faits (≤ aujourd'hui), récit. L'heure est facultative. | ARC §3.3 |
| RG-022 | Statuts de cas : `ouvert`, `en_cours`, `transmis`, `clos`. Transitions autorisées : ouvert → en_cours → (transmis \| clos) ; réouverture d'un cas clos par un admin uniquement. Chaque transition est journalisée avec son auteur. | ARC §3.2 (pas de statut) |
| RG-023 | Un suivi est **append-only** : qualification, action, suivi, date, auteur. Le pair ne peut ni éditer ni supprimer un suivi ; correction par suivi rectificatif ; l'admin peut masquer un suivi avec motif (journalisé). | ARC §3.2 (pas d'édition) |
| RG-024 | Création d'une victime et d'un cas dans une même opération = une transaction unique (tout ou rien). | ARC §3.3 |
| RG-025 | Suppression d'une victime ou d'un cas = suppression logique avec motif obligatoire (admin). La suppression définitive n'a lieu que par la commande de purge de rétention. | SEC-C1 |
| RG-026 | Les pièces jointes sont stockées sur disque privé, ≤ 5 Mo, types autorisés (JPEG, PNG, WebP, PDF), nom généré, ré-encodage des images, téléchargement par contrôleur autorisé ou URL signée à durée courte. | SEC-E4, SEC-E5 |

### 7.4 Messagerie, notifications, rapports
| ID | Règle | Origine |
|---|---|---|
| RG-030 | Une conversation relie des participants explicitement autorisés (admin ↔ pair, éventuellement rattachée à un cas). Les ids de type différent du legacy (admin vs profil) sont remplacés par des participants utilisateurs. | ARC §3.2 chat ; SEC-M6 |
| RG-031 | Les messages sont chiffrés au repos, non supprimables par l'utilisateur, avec accusé de lecture. | SEC-M6 |
| RG-032 | Les e-mails de notification ne contiennent aucune donnée de victime : message générique et lien vers l'application (connexion requise). | SEC-M5 |
| RG-033 | Les rapports reprennent les définitions du legacy (mois, sexe, pair, type de violence, catégorie, type de service, général) avec l'année en plus du mois ; pour un pair, le périmètre est limité à ses cas. Pour un non-admin, les cellules d'effectif < 5 sont masquées (seuil paramétrable). | ARC §3.2 (mois sans année) |
| RG-034 | Tout export est produit côté serveur, soumis à permission, journalisé (qui, quoi, filtres, nombre de lignes) et le fichier temporaire est supprimé après téléchargement. | ARC §3.2, SEC-E4 |

### 7.5 Conformité et exploitation
| ID | Règle | Origine |
|---|---|---|
| RG-040 | Toute écriture (création, modification, suppression, changement de statut) et toute **consultation d'une fiche victime ou cas** sont journalisées (auteur, IP, date, objet, avant/après sans contenu sensible en clair). | SEC-M4, SEC-M5 |
| RG-041 | Rétention : **illimitée par décision du client (2026-12-07)** ; durées paramétrables (valeur nulle = illimitée), aucune purge automatique par défaut ; risque légal consigné dans DECISIONS.md (ADR-012). Ancienne proposition (dossier clos 5 ans → anonymisation ; journaux d'accès 12 mois ; techniques 90 jours) conservée comme option. | SEC-M5 |
| RG-042 | Droits des personnes : une demande d'accès, de rectification ou d'effacement est enregistrée, assignée à un admin, traitée sous 30 jours, avec preuve de traitement. | SEC-M5 |
| RG-043 | En environnement non-production, aucune donnée réelle : import avec anonymisation obligatoire ; comptes de démonstration uniquement en `APP_ENV=local`. | Décision client |
| RG-044 | Les dumps réels, `.env`, journaux et clés ne sont jamais versionnés. | SEC-C5, ARC-S9 |
| RG-045 | Aucun cookie non essentiel ni outil de mesure sans consentement ; pas de Google Universal Analytics (arrêté). | FSE-P3 |

## 8. Contraintes légales et conformité

| Sujet | Exigence | Traduction dans le projet |
|---|---|---|
| Cadre applicable | Loi béninoise : Code du numérique (livre V, protection des données à caractère personnel) et autorité de contrôle APDP ; RGPD à titre de référence (bonne pratique, éventuels partenaires européens). Texte et articles exacts à faire valider par un juriste. | [NFRS.md](NFRS.md) §Conformité ; RG-015, RG-040 à RG-042 |
| Données sensibles | Violences subies, santé, vie sexuelle/orientation : catégories particulières, interdites de traitement sauf base légale (consentement explicite, intérêt vital, mission d'intérêt public/association à but non lucratif). | Consentement tracé, chiffrement des champs, minimisation (RG-015, RG-016) |
| Analyse d'impact (AIPD) | Obligatoire (données sensibles, personnes vulnérables). | Livrable de la phase 11 (voir [PLAN_IMPLEMENTATION.md](PLAN_IMPLEMENTATION.md)) |
| Registre des traitements | À tenir à jour. | Modèle fourni en annexe de la recette |
| Information des personnes | Mentions de collecte et de consentement lisibles, en français, version datée. | Écran de consentement versionné ; pages légales publiques |
| Rétention | Durées limitées et justifiées. | RG-041, commande planifiée de purge/anonymisation |
| Droits | Accès, rectification, effacement, opposition. | RG-042, module « Droits des personnes » |
| Sécurité et violation | Mesures techniques adaptées ; notification de violation à l'autorité sous 72 h. | Procédure d'incident dans [NFRS.md](NFRS.md) ; journalisation |
| Violation potentielle existante | Les fichiers exposés par URL (SEC-C5) et la période d'exposition constituent une violation potentielle à documenter par le client avant la reprise de service. | Risque R-01 ; action client hors développement |
| Transferts | Hébergement et sous-traitants (SMTP, sauvegarde) : localisation à documenter. | Q-09 |
| Mineurs | Possibles bénéficiaires : règles spécifiques (représentant légal, protection de l'enfance). | Q-07 |
| Secret professionnel | Les pairs sont tenus à la confidentialité ; engagement signé à l'activation du compte. | Case d'engagement à la première connexion, tracée |

## 9. Contraintes techniques et décisions client

Voir [SRS.md](SRS.md) §3 pour la justification. Résumé : PHP 8.3, Laravel 13.x, Livewire 4 + `wire:navigate`, Alpine.js, Tailwind, Vite, MySQL 8, SweetAlert2, Fortify + 2FA, spatie/laravel-permission et activitylog, Policies, Form Requests, stockage privé, chiffrement `encrypted`, Pest/PHPUnit ; design system `besyp-refonte` (Montserrat, boutons pilule 48 px, rayon 28 px) ; hébergement cPanel envisagé (contrainte à confirmer : Q-09) ; GitHub en fin de projet uniquement.

## 10. Risques

| ID | Risque | Probabilité | Impact | Mitigation |
|---|---|---|---|---|
| R-01 | Violation de données déjà survenue (fichiers `error_log`, configuration exposés, SEC-C5, SEC-C1 à C3) | Moyenne | Critique | Rotation des secrets, revue des comptes admin suspects et des suppressions, notification APDP si nécessaire (action client), AIPD |
| R-02 | Dump legacy indisponible ou incomplet : types et référentiels inconnus | Moyenne | Élevé | Dump exigé avant la phase 10 ; schéma d'import tolérant ; rapport d'anomalies |
| R-03 | Qualité des données legacy (orphelins, doublons, `number_cas` en double, valeurs libres, chat à ids mélangés) | Élevée | Moyen | Règles de nettoyage et file d'anomalies (voir [BASE_DE_DONNEES.md](BASE_DE_DONNEES.md) §10) |
| R-04 | Écart des rapports vs legacy (le legacy est la « vérité métier » mais contient des bugs) | Moyenne | Élevé | Tests de parité avec liste d'écarts attendus et validés par le client |
| R-05 | Adoption par les pairs (nouvelle interface, 2FA) | Moyenne | Moyen | Parcours simples, formation, 2FA recommandée côté pair en phase pilote |
| R-06 | SMTP indisponible : pas de reset de mot de passe ni de notifications (aucun envoi réel dans le legacy) | Moyenne | Élevé | Prérequis infrastructure ; journal d'e-mails ; test d'envoi dans les paramètres |
| R-07 | Hébergement mutualisé (limites : connexions MySQL, pas de worker permanent, cron minimal) | Moyenne | Moyen | Files en base + cron `schedule:run`, rétention de connexions, voir [NFRS.md](NFRS.md) |
| R-08 | Perte de la clé de chiffrement (`APP_KEY`) = perte des données chiffrées | Faible | Critique | Procédure de sauvegarde de clé séparée, rotation documentée |
| R-09 | Compatibilité de version : Livewire 4.4 et Laravel 13.45 récents (versions majeures jeunes) | Moyenne | Moyen | Verrouiller les versions dans `composer.lock`, CI sur versions figées |
| R-10 | Sur-collecte de données sensibles par habitude | Moyenne | Élevé | RG-016, revue des champs en recette |
| R-11 | Photos de victimes : sensibilité, usage non justifié | Moyenne | Élevé | Photo facultative, désactivable par paramètre, privée, flou en liste |
| R-12 | Dérive de périmètre (parcours victime, SMS, push) | Moyenne | Moyen | Hors périmètre v1 explicite (§5.2) |

## 11. Hypothèses et questions ouvertes

Hypothèses retenues par défaut (à confirmer) : H-1 pas de compte victime en v1 ; H-2 pairs ne voient pas les autres pairs (annuaire réduit à l'admin) ; H-3 type de service à choix multiple ; H-4 un cas appartient à un seul pair responsable ; H-5 durée de rétention 5 ans après clôture.

| ID | Question | À trancher par | Impact |
|---|---|---|---|
| Q-01 | Types réels des colonnes et valeurs des référentiels (dump) | BESYP / hébergeur | Mapping d'import |
| Q-02 | La victime doit-elle un jour accéder à l'application (portail, chat côté victime) ? | BESYP | Périmètre, sécurité |
| Q-03 | Le rôle `guest` a-t-il une utilité ? | BESYP | Modèle de rôles |
| Q-04 | Les pairs doivent-ils voir la liste des autres pairs (legacy : oui) ? | BESYP | Policies, annuaire |
| Q-05 | L'orientation sexuelle / identité de genre doit-elle être collectée ? | BESYP + juriste | Minimisation, chiffrement |
| Q-06 | Durées de rétention et base légale exacte | BESYP + juriste | RG-041 |
| Q-07 | Traitement des victimes mineures | BESYP + juriste | Champs, consentement |
| Q-08 | Le chat est-il un canal avec la victime (legacy : admin → profil) ou interne au personnel ? | BESYP | Module chat |
| Q-09 | Hébergement (cPanel mutualisé ou VPS), SMTP, localisation des sauvegardes | BESYP / hébergeur | Files, cron, conformité |
| Q-10 | Un cas peut-il être transféré à un autre pair ? Qui valide ? | BESYP | Workflow |
| Q-11 | Statut de cas : valeurs exactes attendues par l'observatoire | BESYP | RG-022 |
| Q-12 | Le consentement doit-il être recueilli par signature, case ou document ? | BESYP + juriste | Preuve |

## 12. Matrice de traçabilité vers l'audit

| Constat d'audit | Gravité | Besoin(s) BM | Règle(s) RG | Où c'est traité |
|---|---|---|---|---|
| SEC-C1 Suppressions/promotion anonymes, SQL injectable (= ARC-S1) | Critique | BM-001, BM-004 | RG-004, RG-025 | SRS EX-SEC-01, EX-SEC-02 ; PLAN_DE_TESTS TS-01 |
| SEC-C2 Reset de mot de passe détourné (= ARC-S2) | Critique | BM-002 | RG-008 | SRS EX-AUT-04 ; TS-03 |
| SEC-C3 Inscription ouverte vers l'admin (= ARC-S3, ARC-S4) | Critique | BM-001, BM-003 | RG-001, RG-002, RG-003 | SRS EX-AUT-01, EX-AUT-02 ; TS-04 |
| SEC-C4 IDOR sur victimes/cas (= ARC-S5) | Critique | BM-008 | RG-004, RG-005, RG-014 | SRS EX-VIC-03, EX-CAS-03 ; TS-02 |
| SEC-C5 Fichiers sensibles exposés (= ARC-S9) | Critique | BM-016 | RG-044 | SRS EX-SEC-05, NFRS ; TS-05 |
| SEC-E1 Injections SQL (= ARC-S6) | Élevé | BM-001 | — | EX-ARC-04 (Eloquent, Form Requests) |
| SEC-E2 Pas de CSRF | Élevé | BM-001 | — | EX-SEC-03 |
| SEC-E3 Sessions faibles, pas de limitation, pas de 2FA (= ARC-S8) | Élevé | BM-001 | RG-003, RG-006, RG-007 | EX-AUT-03, EX-AUT-05 |
| SEC-E4 Données et photos accessibles | Élevé | BM-008, BM-016 | RG-004, RG-014, RG-016, RG-026 | EX-VIC-05, EX-SEC-04 |
| SEC-E5 Téléversements | Élevé | BM-005 | RG-026 | EX-VIC-05 |
| SEC-E6 XSS | Élevé | BM-001 | — | EX-SEC-06 (Blade, CSP) |
| SEC-E7 En-têtes, erreurs affichées | Élevé | BM-001 | — | EX-SEC-07 ; NFRS |
| SEC-M1 à M8 (redirections, accès par id, .htaccess, journal, consentement, chat, comptes, service worker) | Moyen | BM-003, BM-009, BM-013, BM-016 | RG-001, RG-015, RG-030, RG-040 | Voir SRS et FRS |
| SEC-F1 à F5 | Faible | BM-015 | — | NFRS (dépendances, accessibilité) |
| ARC-S7 (e(), uploads, gardes manquantes) | Moyen | BM-001 | RG-004 | EX-SEC-06 |
| FSE-S1 à S10 (SEO) | Haute à basse | BM-015 | RG-045 | NFRS §SEO ; FRS module PWA |
| FSE-A1 à A10 (accessibilité) | Haute à basse | BM-015 | — | NFRS §Accessibilité |
| FSE-P1 à P6 (performance) | Haute à basse | BM-015 | — | NFRS §Performance |
| Dette technique (SEC §5) | — | BM-017 | RG-043, RG-044 | SRS §Architecture, STANDARDS_DEVELOPPEMENT |
