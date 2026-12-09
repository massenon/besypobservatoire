# Documentation de cadrage : besypo-laravel

Refonte Laravel de l'application legacy « EYA – BESYPO Observatoire National » (suivi de victimes et de cas de violences ; rôles admin et pair). Version de la documentation : 1.0, 7 décembre 2026. Langue : français.

Stack du squelette : PHP 8.3, Laravel 13.45, Livewire 4.4 (`wire:navigate`), Alpine.js, Tailwind, Vite, MySQL 8. Les versions sont à épingler en phase 0.

## 1. Ordre de lecture

| # | Document | Question à laquelle il répond | Lecteurs |
|---|---|---|---|
| 1 | [BRS.md](BRS.md) | Pourquoi et pour qui ? Quelles règles métier, quel cadre légal, quels risques ? | Client, direction, juriste |
| 2 | [PRD.md](PRD.md) | Quel produit ? Personas, parcours, priorités, user stories, KPIs | Client, product owner |
| 3 | [SRS.md](SRS.md) | Quelles exigences logicielles et quelle architecture ? | Développeurs, architecte |
| 4 | [FRS.md](FRS.md) | Que fait chaque écran, onglet, état, message ? | Développeurs, testeurs, UX |
| 5 | [NFRS.md](NFRS.md) | Quelle performance, sécurité, accessibilité, SEO, exploitation ? | Développeurs, exploitant |
| 6 | [BASE_DE_DONNEES.md](BASE_DE_DONNEES.md) | Quel modèle de données ? Comment migrer l'existant ? | Développeurs, exploitant |
| 7 | [PLAN_IMPLEMENTATION.md](PLAN_IMPLEMENTATION.md) | Dans quel ordre, avec quels livrables et critères de sortie ? | Chef de projet, développeurs |
| 8 | [PLAN_DE_TESTS.md](PLAN_DE_TESTS.md) | Comment prouver que c'est correct et sûr ? | Testeurs, développeurs, client |
| 9 | [STANDARDS_DEVELOPPEMENT.md](STANDARDS_DEVELOPPEMENT.md) | Comment écrire, revoir, versionner le code ? | Développeurs |

Parcours rapides : client (BRS, PRD, FRS) ; développeur (SRS, FRS, BASE_DE_DONNEES, STANDARDS) ; sécurité (BRS §7-8, NFRS §2-3, PLAN_DE_TESTS §6) ; exploitation (NFRS §6-8, BASE_DE_DONNEES §10, PLAN_IMPLEMENTATION phases 10-11).

> **Décisions du client du 2026-12-07** (pas de mode sombre, pas de Turnstile, rôles, rétention illimitée, hébergement cPanel…) : voir [DECISIONS.md](DECISIONS.md). Proposition pour les victimes mineures : [PROPOSITION_MINEURS.md](PROPOSITION_MINEURS.md). Déploiement : [DEPLOIEMENT_CPANEL.md](DEPLOIEMENT_CPANEL.md).

## 2. Documents d'instructions complémentaires

Rédigés séparément (par un autre rédacteur) dans le même dossier ; les documents ci-dessus les citent **par leur nom** : `ROLES_ET_PERMISSIONS.md` (matrice rôles/permissions détaillée), `UI_UX_DESIGN_SYSTEM.md`, `LAYOUT.md`, `TOAST.md`, `NOTIFICATIONS_SYSTEM.md`, `SECURITE_LOGIN.md`, `CARTOGRAPHIE_DES_MODULES.md`, `GLOSSAIRE.md`. En cas de divergence : les règles de gestion (RG) et exigences (EX) de ce jeu de documents prévalent jusqu'à arbitrage explicite ; ces documents précisent l'implémentation.

## 3. Glossaire des identifiants

| Préfixe | Signification | Défini dans | Exemple |
|---|---|---|---|
| `BM-nnn` | Besoin métier | BRS §6 | BM-008 |
| `OBJ-n` | Objectif métier | BRS §4 | OBJ-1 |
| `RG-nnn` | Règle de gestion (normative) | BRS §7 | RG-004 |
| `R-nn` | Risque | BRS §10 | R-01 |
| `Q-nn` | Question ouverte pour le client | BRS §11 (+ Q-13 dans NFRS §12) | Q-02 |
| `H-n` | Hypothèse de travail | BRS §11 | H-1 |
| `F-nn` | Fonctionnalité priorisée (MoSCoW) | PRD §4 | F-05 |
| `PC-nn` | Parcours clé | PRD §3 | PC-03 |
| `US-nnn` | User story avec critères d'acceptation | PRD §5 | US-040 |
| `EX-<DOM>-nn` | Exigence logicielle ou non fonctionnelle | SRS §5, NFRS | EX-CAS-02 |
| `DA-nn` | Décision d'architecture | SRS §7 | DA-02 |
| `SCR-<MOD>-nn` | Écran | FRS | SCR-VIC-02 |
| `MSG-<MOD>-nn` | Message utilisateur | FRS §15 | MSG-VIC-01 |
| `TU-/TF-/TL-/TS-/TI-nn`, `ARCH-nn` | Tests unitaires, fonctionnels, Livewire, sécurité, import, architecture | PLAN_DE_TESTS | TS-02 |
| `SEC-C/E/M/F n` | Constats de l'audit de sécurité : Critique, Élevé, Moyen, Faible | Audit sécurité | SEC-C4 |
| `ARC-Sn` | Constats de sécurité de l'audit d'architecture (§1) ; `ARC §x` renvoie à une section | Audit architecture | ARC-S5 |
| `FSE-S/A/P n` | Constats de l'audit front : SEO, Accessibilité, Performance | Audit front/SEO | FSE-A1 |

Domaines `EX-` : `AUT` authentification et comptes, `REF` référentiels, `PAI` pairs, `VIC` victimes, `CAS` cas et suivi, `CHT` chat, `NTF` notifications, `RAP` rapports, `DSH` tableau de bord, `PAR` paramètres, `JRN` journal, `PWA` PWA, `CNF` conformité, `SEC` sécurité, `ARC` architecture, `IMP` import, `PER` performance, `ACC` accessibilité, `SEO`, `OPS` exploitation, `QUA` qualité, `UX` ergonomie.

Concordance des codes d'audit entre rapports : SEC-C1 = ARC-S1 ; SEC-C2 = ARC-S2 ; SEC-C3 = ARC-S3 (et ARC-S4 pour l'inscription pair) ; SEC-C4 = ARC-S5 ; SEC-C5 = ARC-S9 ; SEC-E1 = ARC-S6 ; SEC-E3 = ARC-S8.

Les trois rapports d'audit (source de vérité du cadrage) ne sont pas dans le dépôt de code ; ils sont archivés par le chef de projet avec les livrables.

## 4. Décisions du client (rappel)

1. Nouvelle architecture de base **optimale**, sans conservation du schéma legacy ; seeders et commande d'import migrent les données ; dump fourni à l'exécution, jamais committé ; mapping, idempotence, rapport de parité, anonymisation hors production ([BASE_DE_DONNEES.md](BASE_DE_DONNEES.md) §10).
2. **Aucun push GitHub avant l'implémentation 100 % fonctionnelle** ; publication en fin de phase 11.
3. Stack et design system cible fixés (voir en-tête) ; aucun secret dans les documents ni dans le dépôt.

## 5. Questions ouvertes principales

Q-01 dump et référentiels réels ; Q-02 accès direct des victimes ; Q-03 rôle `guest` ; Q-04 visibilité des autres pairs ; Q-05 collecte de l'orientation/identité ; Q-06 rétention et base légale ; Q-07 mineurs ; Q-08 nature du chat ; Q-09 hébergement, SMTP, sauvegardes ; Q-10 transfert de cas ; Q-11 statuts de cas ; Q-12 forme du consentement ; Q-13 masquage rapide de l'écran. Détail : [BRS.md](BRS.md) §11.

## 6. Entretien de la documentation

Chaque modification de code qui change une règle, un écran, une table ou une exigence met à jour le document concerné dans le même changement ; les identifiants ne sont jamais réutilisés ; un identifiant retiré est marqué « abandonné » (pas supprimé) pour garder la traçabilité.
