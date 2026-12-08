# Comportement responsive

Approche **mobile-first**. Quatre largeurs de référence obligatoires : **Desktop 1440, Laptop 1024, Tablette 768, Mobile 390**. Aucun défilement horizontal de page à 320 px (reflow WCAG 1.4.10).

## 1. Points de rupture (Tailwind `screens`)
| Nom | Min-width | Cible | Colonnes de grille |
|---|---|---|---|
| (base) | 0 | Mobile 390 | 4 |
| `sm` | 640 | grand mobile / paysage | 4 |
| `md` | 768 | Tablette | 8 |
| `lg` | 1024 | Laptop | 12 |
| `xl` | 1280 | Desktop | 12 |
| `2xl` | 1440 | Desktop large (contenu max 1440) | 12 |
Gouttières : 16 / 24 / 32 px. Contenu privé : `max-w-[1440px]`.

## 2. Comportement par composant
| Composant | 1440 | 1024 | 768 | 390 |
|---|---|---|---|---|
| Sidebar | fixe 264 px, libellés | fixe repliée 72 px (icônes + tooltip) ou 264 selon préférence | masquée, offcanvas via burger | masquée, offcanvas plein hauteur 88 % |
| Topbar | recherche + cloche + profil | idem | burger + cloche + profil | burger + cloche + profil (recherche dans l'offcanvas) |
| KPI | 4 colonnes | 4 (compactes) ou 2x2 | 2 colonnes | 1 colonne, ou défilement horizontal en carrousel (`snap-x`) si ≥ 4 |
| Accès rapides | 4 | 4 | 2 | 2 (tuile 96 px) |
| Table | complète | colonnes secondaires masquées (`hidden xl:table-cell`) | colonnes essentielles + « Afficher plus » | **cartes empilées** (voir §3) |
| Barre d'outils | une ligne | une ligne | 2 lignes | recherche pleine largeur + bouton « Filtres » ouvrant un offcanvas bas |
| Formulaires | 2-3 colonnes | 2 colonnes | 2 colonnes | 1 colonne, boutons pleine largeur, barre d'action collante |
| Offcanvas CRUD | 480 px à droite | 480 px | 560 px | plein écran (bottom sheet 100 dvh) |
| Modale | 560 px centrée | idem | idem | plein écran ou bottom sheet, max 92 dvh |
| Fil d'Ariane | complet | complet | complet | lien « ← parent » seulement |
| Graphiques | 2 par ligne | 2 | 1 | 1, hauteur 220 px, légende dessous |
| Wizard | stepper horizontal avec libellés | idem | idem | « Étape 2 sur 4 » + barre de progression |
| Accordéons | - | - | - | utilisés pour regrouper les sections longues des fiches (`aria-expanded`) |

## 3. Tables sur mobile (R-RESP-T)
Deux modes selon la table :
- **Cartes (défaut)** : sous `md`, chaque `<tr>` devient un bloc (`display:grid`), chaque `<td>` affiche son libellé via `data-label` (`td::before { content: attr(data-label) }`). Le `<thead>` est masqué visuellement (`sr-only`), la sémantique de tableau est conservée avec `role` natifs (ne pas les supprimer par `display:block` sans `role="table|row|cell"` explicite).
- **Défilement horizontal** pour les tables denses (journal, rapports) : conteneur `overflow-x:auto` avec `tabindex="0"`, `role="region"`, `aria-label="Tableau : …"`, ombre indiquant le défilement ; première colonne collante.
Actions de ligne : menu « Actions » (bouton 44 px) sur mobile.

## 4. Burger, offcanvas, accordéons
Burger : bouton 44x44, 3 traits, `aria-label="Ouvrir le menu"`, `aria-expanded`, devient ✕ à l'ouverture. Offcanvas : `x-trap.noscroll`, Échap, overlay, retour du focus. Accordéons : `<button aria-expanded aria-controls>` + panneau `role="region"`, un seul ouvert par groupe de filtres, plusieurs autorisés dans les fiches ; animation de hauteur ≤ 200 ms (désactivée en `prefers-reduced-motion`).

## 5. Typographie et espacements fluides
`clamp()` pour h1/h2 (voir UI_UX). Corps ≥ 16 px sur mobile (évite le zoom iOS sur les champs : `font-size:16px` minimum sur `input/select/textarea`). Hauteur de ligne ≥ 1,5. Zones tactiles ≥ 44 px, espacées d'au moins 8 px. Utiliser `dvh` pour les panneaux plein écran (barre d'adresse mobile). Orientation libre (pas de verrouillage).

## 6. Tests aux 4 largeurs (obligatoires)
Playwright, projets `desktop-1440` (1440x900), `laptop-1024` (1024x768), `tablet-768` (768x1024), `mobile-390` (390x844) :
```ts
for (const vp of [[1440,900],[1024,768],[768,1024],[390,844]]) {
  test(`pas de débordement ${vp[0]}`, async ({ page }) => {
    await page.setViewportSize({ width: vp[0], height: vp[1] });
    for (const url of pages) {
      await page.goto(url);
      const overflow = await page.evaluate(() => document.documentElement.scrollWidth > document.documentElement.clientWidth);
      expect(overflow, url).toBe(false);
      await expect(page).toHaveScreenshot(`${slug(url)}-${vp[0]}.png`, { maxDiffPixelRatio: 0.01 });
    }
  });
}
```
Commande : `npx playwright test --project=mobile-390 --project=tablet-768 --project=laptop-1024 --project=desktop-1440`. Contrôles manuels en plus : zoom 200 % à 1280 px, texte agrandi 200 %, orientation paysage 844x390.

## 7. Critères d'acceptation
- [ ] 0 débordement horizontal sur toutes les pages aux 4 largeurs (+ 320 px).
- [ ] Burger/offcanvas OK au clavier à 390 et 768 ; sidebar fixe à 1024 et 1440.
- [ ] Toute table lisible à 390 px (cartes ou défilement balisé).
- [ ] Cibles tactiles ≥ 44 px (audit Lighthouse « tap targets »).
- [ ] Formulaires saisissables sans zoom automatique iOS (police ≥ 16 px).
- [ ] Captures de référence versionnées pour chaque page type.
