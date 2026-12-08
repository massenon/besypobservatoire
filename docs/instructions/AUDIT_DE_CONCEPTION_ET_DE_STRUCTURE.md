# Audit de conception et de structure

> **Mise à jour 2026-12-07** : identifiants publics = ULID (colonne `ulid`) ; statuts de cas `ouvert / en_cours / transmis / clos` ; pas de mode sombre. Voir [DECISIONS.md](DECISIONS.md).

Grille à appliquer **pendant** le développement (à chaque revue de PR et à chaque fin de module) pour éviter les défauts du legacy : duplication (`include/functions.php` x2, 3 copies d'assets), incohérences (3 versions de Bootstrap), logique dans les vues, pages mortes. Chaque ligne a un seuil mesurable ; dépasser un seuil = justification écrite en PR ou correction.

## 1. Architecture
| # | Contrôle | Seuil | Mesure |
|---|---|---|---|
| A1 | Couches respectées : Livewire (UI) -> Services/Actions -> Models ; pas de requête Eloquent complexe dans une vue Blade | 0 `::where|DB::` dans `resources/views` | `grep -rnE "::where\|DB::" resources/views` |
| A2 | Composant Livewire = orchestration ; règle métier dans `app/Services` ou `app/Actions` | classe Livewire ≤ 200 lignes ; méthode ≤ 30 lignes | `phpmd`/`pint` + script de comptage |
| A3 | Dépendances entre modules conformes à CARTOGRAPHIE §1 | 0 violation | Deptrac (règles par dossier) |
| A4 | Un seul point d'autorisation par action (Policy) | 100 % des actions Livewire publiques appellent `authorize` | test d'architecture Pest (réflexion) |
| A5 | Pas de contrôleur « fourre-tout » | contrôleur ≤ 150 lignes ; ≤ 7 méthodes | script |
| A6 | Pas de dépendance inutile | 0 paquet inutilisé | `composer unused`, `npx depcheck` |
| A7 | Config via `.env` ; `env()` seulement dans `config/` | 0 hors config | `grep -rn "env(" app routes resources` |

## 2. Duplication
| # | Contrôle | Seuil | Mesure |
|---|---|---|---|
| D1 | Code PHP dupliqué | ≤ 3 % | `phpcpd app --min-lines=8 --min-tokens=70` |
| D2 | JS/CSS dupliqué | ≤ 3 % | `npx jscpd resources --min-lines 8` |
| D3 | Formulaires admin/pair identiques mutualisés (Form Object + composant partagé) | 0 doublon `Admin\X\Form` / `Pair\X\Form` au contenu identique à > 70 % | revue + jscpd |
| D4 | Un seul composant par pattern UI (bouton, table, KPI, modale) | 0 `<button class="bp-btn` hors `x-ui.button` | grep |
| D5 | Une seule source de tokens | 0 couleur hexadécimale hors `app.css` (thème) | `grep -rE "#[0-9a-fA-F]{6}" resources/views resources/js` |
| D6 | Une seule bibliothèque par besoin (icônes, toasts, graphiques) | 1 | `package.json` |
| D7 | Chaînes répétées (libellés de statut, messages) en fichiers de langue / enums | 0 littéral de statut en dur | `grep -rn "'ouvert'\|'clos'" app resources` |

## 3. Dette et complexité
| # | Contrôle | Seuil | Mesure |
|---|---|---|---|
| T1 | Analyse statique | Larastan niveau ≥ 6 (cible 8), 0 erreur | `vendor/bin/phpstan analyse` |
| T2 | Style | 0 écart | `vendor/bin/pint --test` |
| T3 | Complexité cyclomatique | ≤ 10 par méthode | phpmd `cyclomaticcomplexity` |
| T4 | Fichiers volumineux | PHP ≤ 300 lignes, Blade ≤ 250 lignes | `find app resources -name "*.php" \| xargs wc -l \| sort -n` |
| T5 | TODO/FIXME | 0 sans ticket | `grep -rnE "TODO\|FIXME" app resources` |
| T6 | Code mort | 0 route/composant/vue non référencé | `php artisan route:list`, `grep` des vues, `vendor/bin/phpstan` avec `unused` |
| T7 | Tests | couverture ≥ 70 % global ; 90 % Policies/Services | `php artisan test --coverage --min=70` |
| T8 | Dépendances obsolètes | 0 majeure en retard > 6 mois non justifiée | `composer outdated --direct` |
| T9 | Warnings PHP en logs | 0 en recette (le legacy en avait des milliers) | `grep -c "Undefined" storage/logs/*.log` |

## 4. Base de données (voir BASE_DE_DONNEES)
| # | Contrôle | Seuil |
|---|---|---|
| B1 | Toute FK a un index et une contrainte `ON DELETE` explicite | 100 % |
| B2 | Chaque table métier : `ulid`, `timestamps`, `softDeletes` (sauf pivots) | 100 % |
| B3 | Unicités applicatives doublées d'index uniques (numéro de cas, e-mail, slug) | 100 % |
| B4 | Migrations réversibles (`down`) et idempotentes | 100 % |
| B5 | Aucune requête > 100 ms sur le jeu de démonstration volumineux (10 000 cas) | 0 |
| B6 | Aucune requête sans `LIMIT` dans une liste | 0 |

## 5. Cohérence UI/UX
| # | Contrôle | Seuil |
|---|---|---|
| U1 | Pages conformes à STRICT_RESPECT_PAGE_STRUCTURE | 100 % |
| U2 | Composants `x-ui.*` utilisés partout | 0 balise HTML équivalente en dur |
| U3 | Vocabulaire : un terme = un libellé (GLOSSAIRE) ; « pair », « victime », « cas », « suivi » | 0 synonyme non listé (relecture) |
| U4 | Messages de toast issus du catalogue TOAST §5 | 100 % |
| U5 | Confirmations de suppression via ConfirmsDeletion | 0 `wire:click="delete(` sans confirmation |
| U6 | Tailles de cibles, contrastes, focus | axe 0 violation |

## 6. Grille de revue de page (à copier dans chaque PR)
```
[ ] Page listée dans ARCHITECTURE_DES_PROCESSUS (ou ajoutée)
[ ] Ordre des blocs = STRICT_RESPECT (en-tête, KPI, barre d'outils, table, pagination, états)
[ ] 1 seul h1, hiérarchie sans saut ; images alt+title
[ ] authorize() dans mount et chaque action ; propriétés d'identifiant #[Locked]
[ ] Requêtes : eager loading, pagination serveur, index vérifiés
[ ] KPI testés (valeur = liste filtrée)
[ ] Suppression : logique + confirmation + journal
[ ] Données sensibles : absentes des logs, notifications, URL, titres
[ ] 4 largeurs vérifiées 
[ ] Tests Pest ajoutés (feature + Livewire + autorisation)
```

## 7. Détection des incohérences héritées (checklist d'import)
- Triple exemple de login/inscription -> **un seul** parcours Fortify.
- Deux jeux de fonctions utilitaires -> aucune fonction globale ; Services testés.
- Statuts « en ligne » 0/1 -> `status` enum + `last_seen_at`.
- Identifiants mélangés (chat) -> relations typées.
- Numéro de cas aléatoire -> séquence unique par année.
- Test de consentement inversé -> test unitaire de la règle (consentement requis).
- Types de service en cases à cocher / valeur unique -> décision client puis modèle cohérent (enum ou table pivot).

## 8. Rythme
À chaque PR : §6. À chaque fin de module : §1-5 (script `composer audit:design` regroupant phpstan, pint, phpcpd, phpmd, deptrac, jscpd). Avant livraison : SANITY_CHECK_COMPLET. Les seuils sont versionnés (fichiers `phpstan.neon`, `phpmd.xml`, `deptrac.yaml`) et ne se desserrent que par décision écrite.

## 9. Critères d'acceptation
- [ ] `composer audit:design` retourne 0 erreur.
- [ ] Rapport de duplication ≤ 3 % joint à la livraison.
- [ ] Aucun contrôle de §1-5 en dépassement non justifié.
