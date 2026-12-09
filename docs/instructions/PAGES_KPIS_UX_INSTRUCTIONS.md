# KPIs, accès rapides, filtres et états – par page

> **Mise à jour 2026-12-07** : identifiants publics = ULID (colonne `ulid`) ; statuts de cas `ouvert / en_cours / transmis / clos` ; pas de mode sombre. Voir [DECISIONS.md](DECISIONS.md).

Règles communes : chaque KPI = **définition**, **formule**, **source**, **cible du clic** ; calculé par requête agrégée (`COUNT`/`SUM` indexés, pas de `->get()->count()`), **non mis en cache** (décision D-62 de la phase 8 : mesures sur 60 000 cas ; un compteur doit toujours égaler sa liste). Respect de la portée (pair = ses données). Nombre formaté `fr` (`1 234`), variation vs période précédente avec flèche + texte. Aucune donnée nominative. Carte KPI = lien `<a>` dont le nom accessible contient libellé et valeur.

## 1. Tableau de bord ADMIN (`admin.tableau-bord`)
| KPI | Définition | Formule | Source | Clic |
|---|---|---|---|---|
| Cas ouverts | Cas non clos | `COUNT(cas) WHERE statut IN (ouvert,en_cours) AND deleted_at IS NULL` | `cas` | `/admin/cas?statut=ouvert` |
| Nouveaux cas (30 j) | Cas déclarés sur 30 jours | `COUNT WHERE created_at >= now-30j` (+ variation vs 30 j précédents) | `cas` | `/admin/cas?periode=30j` |
| Cas sans suivi > 7 j | Cas ouverts sans suivi récent | `cas ouverts NOT EXISTS suivi WHERE date_suivi >= now-7j` | `cas`,`suivis` | `/admin/cas?alerte=sans-suivi` |
| Pairs actifs | Pairs au statut actif | `COUNT users role=pair AND status=actif` | `users` | `/admin/pairs?statut=actif` |
| Inscriptions à approuver | Pairs `en_attente` e-mail vérifié | `COUNT status=en_attente AND email_verified_at NOT NULL` | `users` | `/admin/pairs/approbations` |
| Victimes accompagnées | Victimes avec ≥ 1 cas | `COUNT DISTINCT victime_id` | `cas` | `/admin/victimes` |
| Taux de clôture (12 mois) | Part de cas clos | `clos / total` sur 12 mois | `cas` | `/admin/rapports/general` |
Graphiques (Chart.js chargé en `import()` à la demande, avec tableau de données équivalent masqué pour lecteurs d'écran) : cas par mois (12 mois), répartition par type de violence, par catégorie. Listes : 5 derniers cas, 5 dernières inscriptions. Accès rapides : « Nouveau pair », « Approuver (N) », « Cas sans suivi », « Exporter ».

## 2. Tableau de bord PAIR (`pair.tableau-bord`)
| KPI | Formule (scope `pair_id = moi`) | Clic |
|---|---|---|
| Mes cas ouverts | `COUNT statut IN (ouvert,en_cours)` | `/pair/cas?statut=ouvert` |
| Cas à relancer | ouverts sans suivi depuis 7 j | `/pair/cas?alerte=sans-suivi` |
| Mes victimes | `COUNT victimes` | `/pair/victimes` |
| Cas clos (12 mois) | `COUNT statut=clos` | `/pair/cas?statut=clos` |
Accès rapides : « Déclarer un cas », « Ajouter une victime », « Mes cas à relancer ». Liste : 5 derniers cas. Pas de graphique comparatif aux autres pairs.

## 3. Pages liste (colonnes, filtres, recherche, KPIs)
| Page | KPIs (3-4) | Recherche | Filtres | Tri par défaut | Colonnes | Actions ligne |
|---|---|---|---|---|---|---|
| `admin/pairs` | Total, Actifs, Suspendus, En attente | nom, e-mail, téléphone | statut, ville, ancienneté | nom A-Z | Pair (avatar+nom), e-mail, téléphone, cas ouverts, statut, inscrit le | voir, modifier, suspendre/réactiver, supprimer |
| `admin/victimes` | Total, Avec cas ouvert, Nouvelles (30 j) | nom, téléphone (hash de recherche si champs chiffrés) | pair, sexe, ville | création ↓ | Victime, pair, ville, nb cas, créée le | voir, modifier, supprimer |
| `admin/cas` | Ouverts, En cours, Clos, Sans suivi > 7 j | numéro, pair | statut, pair, catégorie, violence, service, période | date du cas ↓ | N° cas, victime (initiales si modérateur), pair, catégorie, violence, service, statut, date | voir, attribuer, clore |
| `admin/suivis` | Total, 7 derniers jours | N° cas | pair, période | date ↓ | Cas, auteur, qualification (tronquée), date | voir le cas |
| `admin/categories`, `admin/violences` | Total, Actifs, Inutilisés | libellé | statut | libellé | Libellé, description, nb cas, statut | modifier, (dés)activer, supprimer |
| `admin/journal` | Événements 24 h, Échecs de connexion 24 h, Accès refusés 24 h | acteur | type d'événement, période, sujet | date ↓ | Date, acteur, action, objet, IP tronquée | détail |
| `admin/exports` | Exports du mois | - | type, période | date ↓ | Type, demandeur, date, taille, expire | télécharger |
| `pair/cas` | Ouverts, Clos, À relancer | numéro | statut, catégorie, période | date ↓ | N° cas, victime, catégorie, violence, statut, date | voir, ajouter un suivi |
| `pair/victimes` | Total, Avec cas ouvert | nom | ville, sexe | nom | Victime, ville, nb cas, dernier cas | voir, modifier, déclarer un cas |
| `notifications` | Non lues, Aujourd'hui | texte | type, lu/non lu | date ↓ | - | marquer lu, supprimer |

## 4. Recherche et filtres (R-F)
R-F1 Recherche `wire:model.live.debounce.300ms`, min 2 caractères, insensible à la casse et aux accents (collation `utf8mb4_unicode_ci`). R-F2 Les filtres sont des `<select>`/cases étiquetés ; chips des filtres actifs avec ✕ et bouton « Réinitialiser » (focus conservé). R-F3 Résultat annoncé : `<p role="status">24 résultats</p>`. R-F4 Filtres persistés en URL (`#[Url]`). R-F5 Recherche sur champs chiffrés impossible en SQL : utiliser des **colonnes d'index aveugle** (`nom_hash`, `telephone_hash` HMAC) pour correspondance exacte, ou ne pas offrir la recherche partielle sur ces champs. R-F6 Tri : en-tête cliquable `<button>`, `aria-sort`. R-F7 Sélecteur de période : 7 j / 30 j / 12 mois / personnalisée (limite 24 mois).

## 5. États vides (textes à utiliser)
| Page | Titre | Texte | Action |
|---|---|---|---|
| Cas (pair) | « Aucun cas pour le moment » | « Déclarez votre premier cas pour commencer le suivi. » | Déclarer un cas |
| Victimes | « Aucune victime enregistrée » | « Ajoutez une personne accompagnée pour pouvoir déclarer un cas. » | Ajouter une victime |
| Résultat de recherche | « Aucun résultat » | « Modifiez ou réinitialisez vos filtres. » | Réinitialiser |
| Approbations | « Aucune inscription en attente » | « Vous êtes à jour. » | - |
| Notifications | « Vous êtes à jour » | « Aucune nouvelle notification. » | - |
Illustration SVG décorative (`aria-hidden`), jamais d'image avec données.

## 6. Critères d'acceptation
- [ ] Chaque KPI listé a un test comparant la valeur affichée à une requête de référence sur le jeu de démonstration.
- [ ] Chaque KPI est cliquable et mène à la liste filtrée donnant **le même nombre**.
- [ ] Un pair ne voit jamais de total global (test avec deux pairs).
- [ ] Aucun KPI > 100 ms (mesuré par `DB::listen` en test) ; index `(pair_id, statut)`, `(statut, created_at)` présents.
- [ ] Graphiques : alternative tabulaire présente.
