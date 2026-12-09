"""
Captures d'écrans (Chrome réel) aux 4 largeurs + axe-core + débordement, pour la refonte Ganho.
Usage : E2E_TAG=avant|apres python scripts/e2e/captures_ui.py  (serveur sur E2E_URL, base locale seedée par seed_local.php).
Sortie : storage/e2e/captures/<tag>/<ecran>_<largeur>.png ; code 0 = rien à signaler (axe + débordement + console, tag « apres »).
"""
import os
import sys
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parent))
from playwright.sync_api import sync_playwright  # noqa: E402

import parcours_phase4 as p4  # noqa: E402
from parcours_phase4 import AXE, BASE, LARGEURS, RACINE, connexion, signaler  # noqa: E402

TAG = os.environ.get("E2E_TAG", "apres")
OUT = RACINE / "storage" / "e2e" / "captures" / TAG
OUT.mkdir(parents=True, exist_ok=True)
console: list[str] = []


def ecran(page, nom: str, axe: bool = True) -> None:
    try:
        page.wait_for_selector('#nprogress', state='detached', timeout=8000)
    except Exception:
        pass
    for (l, h) in LARGEURS:
        page.set_viewport_size({"width": l, "height": h})
        page.wait_for_timeout(300)
        page.screenshot(path=str(OUT / f"{nom}_{l}.png"), full_page=True)
        if TAG != "apres":
            continue
        if page.evaluate("document.documentElement.scrollWidth > document.documentElement.clientWidth + 1"):
            signaler(f"{nom} : débordement horizontal à {l}px")
        if axe and l in (1440, 390):
            page.evaluate(AXE)
            res = page.evaluate("axe.run(document, {runOnly: {type: 'tag', values: ['wcag2a','wcag2aa','wcag21a','wcag21aa','wcag22aa']}}).then(r => r.violations.map(v => ({id: v.id, impact: v.impact, n: v.nodes.length, ex: v.nodes[0].html.slice(0, 140)})))")
            for v in res:
                signaler(f"{nom} @{l}px : axe {v['id']} ({v['impact']}, {v['n']}) ex. {v['ex']}")
    page.set_viewport_size({"width": 1440, "height": 900})


def visiter(page, url: str, nom: str, attente: str = "h1") -> None:
    page.goto(f"{BASE}{url}")
    try:
        page.wait_for_selector(attente, timeout=15000)
    except Exception:
        signaler(f"{nom} : {attente} introuvable")
    page.wait_for_timeout(400)
    ecran(page, nom)


def main() -> int:
    with sync_playwright() as p:
        nav = p.chromium.launch(channel="chrome", headless=True)
        ctx = nav.new_context(viewport={"width": 1440, "height": 900}, locale="fr-FR")
        ctx.set_default_timeout(60000)
        page = ctx.new_page()
        page.on("console", lambda m: console.append(f"{page.url} : {m.text}") if m.type in ("error", "warning") else None)
        page.on("pageerror", lambda e: console.append(f"{page.url} : {e}"))

        for url, nom in [("/", "pub_accueil"), ("/connexion", "auth_connexion"), ("/inscription", "auth_inscription_etape1"),
                         ("/mot-de-passe-oublie", "auth_mdp_oublie"), ("/page-inexistante-xyz", "erreur_404")]:
            visiter(page, url, nom)
        # Inscription : étapes 2 et 3 (sans soumettre)
        page.goto(f"{BASE}/inscription")
        page.wait_for_selector("h1")

        print("== Pair")
        connexion(page, "pair.a.e2e@besypo.invalid")
        ecran(page, "pair_tableau_de_bord")
        for url, nom in [("/pair/victimes", "pair_victimes"), ("/pair/victimes/nouvelle", "pair_victime_nouvelle"),
                         ("/pair/cas", "pair_cas"), ("/pair/cas/nouveau", "pair_cas_nouveau"), ("/profil/securite", "profil_securite")]:
            visiter(page, url, nom)
        page.goto(f"{BASE}/pair/victimes")
        page.locator("td a.pair-nom, .bp-table-stack a.pair-nom").first.click()
        page.wait_for_selector("text=Fiche VIC")
        page.wait_for_timeout(400)
        ecran(page, "pair_victime_fiche")
        # Masquage rapide + verrouillage
        page.keyboard.press("Alt+Shift+M")
        page.wait_for_url("**/verrouillage", timeout=40000)
        page.wait_for_timeout(400)
        ecran(page, "verrouillage_masque", axe=True)
        page.fill("input[name=password]", p4.MDP)
        page.click("button[type=submit]")
        page.wait_for_url("**/tableau-de-bord**", timeout=10000)
        # Toast
        page.evaluate("window.bpToast({type:'success', message:'Enregistrement effectué.'})")
        page.wait_for_selector(".bp-toast")
        page.wait_for_timeout(600)
        page.screenshot(path=str(OUT / "toast_success_1440.png"))
        page.evaluate("window.bpToast({type:'error', message:'Une erreur est survenue.'})")
        page.wait_for_timeout(5000)
        page.screenshot(path=str(OUT / "toast_error_1440.png"))
        page.goto(f"{BASE}/tableau-de-bord")
        page.click("summary[aria-haspopup=menu]")
        page.screenshot(path=str(OUT / "menu_compte_1440.png"))
        page.set_viewport_size({"width": 390, "height": 844})
        page.reload()
        page.click("button.burger")
        page.wait_for_selector("#offcanvas-nav")
        page.wait_for_timeout(400)
        page.screenshot(path=str(OUT / "offcanvas_390.png"))
        page.set_viewport_size({"width": 1440, "height": 900})
        page.goto(f"{BASE}/tableau-de-bord")
        page.click("form[data-logout] button, button[data-logout]") if page.locator("button[data-logout]").count() else None
        ctx.clear_cookies()

        print("== Admin")
        connexion(page, "admin.e2e@besypo.invalid", deux_facteurs=True)
        ecran(page, "admin_tableau_de_bord_partage")
        for url, nom in [("/admin/tableau-de-bord", "admin_administration"), ("/admin/pairs", "admin_pairs"), ("/admin/pairs/nouveau", "admin_pair_nouveau"),
                         ("/admin/demandes-inscription", "admin_demandes"), ("/admin/victimes", "admin_victimes"), ("/admin/cas", "admin_cas"),
                         ("/admin/referentiels", "admin_referentiels"), ("/admin/parametres", "admin_parametres")]:
            visiter(page, url, nom)
        page.goto(f"{BASE}/admin/pairs")
        page.locator("a.pair-nom").first.click()
        page.wait_for_selector("h1")
        page.wait_for_timeout(500)
        ecran(page, "admin_pair_fiche")
        # Confirmation SweetAlert2 (action avec confirmation sur la fiche pair)
        btn = page.locator("button[data-swal]").first
        if btn.count():
            btn.click()
            page.wait_for_selector(".swal2-popup", state="visible")
            page.wait_for_timeout(500)
            for l, h in [(1440, 900), (390, 844)]:
                page.set_viewport_size({"width": l, "height": h})
                page.wait_for_timeout(300)
                page.screenshot(path=str(OUT / f"swal_confirmation_{l}.png"))
            page.evaluate(AXE)
            res = page.evaluate("axe.run(document.querySelector('.swal2-popup'), {runOnly: {type: 'tag', values: ['wcag2a','wcag2aa']}}).then(r => r.violations.map(v => v.id + ':' + v.nodes[0].html.slice(0,100)))")
            for v in res:
                signaler(f"swal : axe {v}")
            page.keyboard.press("Escape")
        nav.close()

    if TAG == "apres":
        for c in console:
            # Bruit connu : 404 volontaire de la page d'erreur testée ; avertissement Chrome « preload non utilisé » après une navigation Livewire (fusion du <head>).
            if "favicon" not in c and "page-inexistante-xyz" not in c and "preloaded using link preload" not in c:
                signaler(f"console : {c}")
    print("Problèmes :", len(p4.problemes))
    return 1 if p4.problemes else 0


if __name__ == "__main__":
    sys.exit(main())
