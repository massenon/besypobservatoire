"""
Parcours navigateur de la phase 5 (Chrome réel, Playwright) : déclaration, fiche, suivis, statuts, pièces, corbeille, accès croisé,
axe-core WCAG A/AA et débordement horizontal aux 4 largeurs. BASE LOCALE : `php scripts/e2e/seed_local.php`, serveur
`php artisan serve --port=8765`, puis `python scripts/e2e/parcours_phase5.py`, enfin `php scripts/e2e/cleanup_local.php storage/e2e/baseline.json`.
Mesure aussi la durée de la déclaration d'un cas à 390 px (objectif < 3 min). Sortie 0 = rien à signaler.
"""
import sys
import time
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parent))
from playwright.sync_api import sync_playwright  # noqa: E402

import parcours_phase4 as p4  # noqa: E402
from parcours_phase4 import BASE, SORTIE, confirmer_swal, connexion, controles, deconnexion, png, signaler  # noqa: E402


def attendre_toast(page, texte: str) -> None:
    try:
        page.wait_for_selector(f"text={texte}", timeout=8000)
    except Exception:
        signaler(f"toast ou message « {texte} » absent")


def main() -> int:
    erreurs_console: list[str] = []
    with sync_playwright() as p:
        nav = p.chromium.launch(channel="chrome", headless=True)
        ctx = nav.new_context(viewport={"width": 1440, "height": 900}, locale="fr-FR")
        ctx.set_default_timeout(60000)
        page = ctx.new_page()
        page.on("console", lambda m: erreurs_console.append(f"{page.url} : {m.text}") if m.type in ("error", "warning") else None)
        page.on("pageerror", lambda e: erreurs_console.append(f"{page.url} : {e}"))
        image = png(SORTIE / "justificatif.png")

        print("== Pair A : liste vide, déclaration depuis la fiche victime (mobile, chronométrée)")
        connexion(page, "pair.a.e2e@besypo.invalid")
        page.goto(f"{BASE}/pair/cas")
        page.wait_for_selector("h1")
        controles(page, "cas liste vide ou initiale")
        page.goto(f"{BASE}/pair/victimes")
        page.locator("td a.pair-nom").first.click()
        page.wait_for_selector("text=Fiche VIC")
        page.click("button[role=tab]:has-text('Cas')")
        page.wait_for_selector("a:has-text('Déclarer un cas')")
        controles(page, "victime onglet cas")

        page.set_viewport_size({"width": 390, "height": 844})
        debut = time.time()
        page.click("a:has-text('Déclarer un cas')")
        page.wait_for_selector("text=Étape 2")
        controles(page, "cas assistant faits")
        page.select_option("#f-form\\.categorieId", index=1)
        page.select_option("#f-form\\.typeViolenceId", index=1)
        page.click("button:has-text('Continuer')")
        page.wait_for_selector("text=Étape 3")
        page.check("input[wire\\:model='form.services'] >> nth=0")
        page.click("button:has-text('Continuer')")
        page.wait_for_selector("text=Étape 4")
        page.fill("#f-form\\.recit", "Récit synthétique de parcours : aucune donnée réelle.")
        page.click("button:has-text('Continuer')")
        page.wait_for_selector("text=Étape 5")
        controles(page, "cas assistant recap")
        page.click("button:has-text('Déclarer le cas')")
        page.wait_for_selector("h1:has-text('Cas CAS-')")
        duree = time.time() - debut
        print(f"  déclaration à 390 px : {duree:.1f} s")
        if duree > 180:
            signaler(f"déclaration trop longue : {duree:.0f} s")
        page.set_viewport_size({"width": 1440, "height": 900})
        attendre_toast(page, "a été créé")
        numero = page.locator("h1").inner_text().replace("Cas ", "").strip()
        url_cas = page.url
        controles(page, "cas fiche resume")

        print("== Récit, suivis, statut")
        page.click("button:has-text('Afficher le récit')")
        page.wait_for_selector("text=Récit synthétique de parcours")
        controles(page, "cas fiche recit")
        page.click("button[role=tab]:has-text('Suivi')")
        page.wait_for_selector("text=Aucun suivi")
        page.click("button:has-text('Ajouter un suivi') >> nth=0")
        page.wait_for_selector("dialog[open]")
        page.click("dialog[open] button:has-text('Enregistrer le suivi')")
        page.wait_for_selector("text=Saisissez au moins l'action menée ou le suivi")
        controles(page, "cas dialogue suivi erreur")
        page.fill("#f-suivi-action", "Entretien d'écoute (parcours).")
        page.fill("#f-suivi-qualif", "Écoute")
        page.click("dialog[open] button:has-text('Enregistrer le suivi')")
        attendre_toast(page, "Suivi ajouté")
        page.wait_for_selector("text=Entretien d'écoute")
        controles(page, "cas suivi chronologie")
        page.click("button:has-text('Rectifier')")
        page.wait_for_selector("dialog[open]")
        page.fill("#f-suivi-action", "Précision apportée.")
        page.click("dialog[open] button:has-text('Enregistrer le suivi')")
        attendre_toast(page, "rectificatif")
        page.wait_for_selector("text=Rectifié")
        page.click("button:has-text('Passer en cours')")
        confirmer_swal(page)
        attendre_toast(page, "En cours")
        controles(page, "cas apres statut")

        print("== Pièces, historique, modification")
        page.click("button[role=tab]:has-text('Pièces jointes')")
        page.set_input_files("#f-fichier-cas", str(image))
        page.wait_for_timeout(1200)
        page.click("form button[type=submit]:has-text('Ajouter')")
        attendre_toast(page, "Pièce jointe ajoutée")
        controles(page, "cas pieces")
        page.click("button[role=tab]:has-text('Victime')")
        controles(page, "cas victime")
        page.click("button[role=tab]:has-text('Historique')")
        page.wait_for_selector("text=Cas déclaré")
        controles(page, "cas historique")
        page.click("a:has-text('Modifier')")
        page.wait_for_selector("text=Étape 1")
        page.fill("#f-form\\.lieu", "Cotonou")
        controles(page, "cas modification faits")
        page.click("button:has-text('Continuer')")
        page.wait_for_selector("text=Étape 2")
        page.click("button:has-text('Continuer')")
        page.wait_for_selector("text=Étape 3")
        page.click("form.form-page button[type=submit]")
        attendre_toast(page, "Modifications enregistrées")

        print("== Liste, filtres, tri")
        page.goto(f"{BASE}/pair/cas")
        page.wait_for_selector(f"text={numero}")
        controles(page, "cas liste remplie")
        page.fill("#cas-recherche", numero)
        page.wait_for_timeout(900)
        if page.locator("td a.pair-nom").count() != 1:
            signaler("recherche par numéro : un seul résultat attendu")
        page.click("th button:has-text('Numéro'), th a:has-text('Numéro')")
        page.goto(f"{BASE}/pair/cas?statut=en_cours&sans_suivi=30")
        controles(page, "cas liste filtree vide")
        deconnexion(page)

        print("== Pair B : accès croisé")
        connexion(page, "pair.b.e2e@besypo.invalid")
        rep = page.goto(url_cas)
        if rep is None or rep.status != 404:
            signaler(f"pair B sur le cas d'un autre pair : {rep.status if rep else '?'} au lieu de 404")
        rep = page.goto(f"{BASE}/admin/cas")
        if rep is None or rep.status != 403:
            signaler("pair B sur /admin/cas : 403 attendu")
        deconnexion(page)

        print("== Admin : masquage, signalement, clôture, réouverture, corbeille")
        connexion(page, "admin.e2e@besypo.invalid", True)
        page.goto(url_cas.replace("/pair/", "/admin/"))
        page.wait_for_selector("h1:has-text('Cas CAS-')")
        page.click("button[role=tab]:has-text('Suivi')")
        page.wait_for_selector("text=Précision apportée")
        controles(page, "admin cas suivi")
        page.locator("ol.chrono button:has-text('Masquer')").first.click()
        confirmer_swal(page, {"motif": "Information inutile (parcours)"})
        attendre_toast(page, "Suivi masqué")
        page.click("button[role=tab]:has-text('Résumé')")
        page.click("button:has-text('Enregistrer un signalement')")
        page.wait_for_selector("dialog[open]")
        page.fill("#f-sigAutorite", "Autorité de test")
        controles(page, "admin cas signalement", axe=False)
        page.click("dialog[open] button:has-text('Enregistrer')")
        attendre_toast(page, "Signalement enregistré")
        page.wait_for_selector("text=Autorité de test")
        page.click("button:has-text('Clore le cas')")
        confirmer_swal(page, {"motif": "Situation résolue (parcours)"})
        attendre_toast(page, "Clos")
        page.wait_for_selector("text=lecture seule")
        controles(page, "admin cas clos")
        page.click("button:has-text('Rouvrir le cas')")
        confirmer_swal(page, {"motif": "Nouveau fait (parcours)"})
        attendre_toast(page, "rouvert")
        page.click("button:has-text('Supprimer')")
        confirmer_swal(page, {"motif": "Doublon (parcours)", "comprends": ""})
        page.wait_for_url("**/admin/cas")
        page.goto(f"{BASE}/admin/cas?statut=corbeille")
        page.wait_for_selector(f"text={numero}")
        controles(page, "admin cas corbeille")
        page.click(f"tr:has-text('{numero}') button:has-text('Restaurer')")
        confirmer_swal(page)
        attendre_toast(page, "Cas restauré")
        page.goto(f"{BASE}/admin/cas")
        controles(page, "admin cas liste")
        nav.close()

    for e in erreurs_console:
        if "favicon" in e.lower():
            continue
        signaler("console : " + e)
    print(f"\n{len(p4.problemes)} point(s) à signaler.")
    return 1 if p4.problemes else 0


if __name__ == "__main__":
    sys.exit(main())
