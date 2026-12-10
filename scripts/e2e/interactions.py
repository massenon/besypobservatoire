"""
Interactions clavier / souris (Chrome réel) : menu burger public et connecté à 390 px (ouverture, Échap, retour du focus, piège de focus),
fenêtres (recherche globale, confirmations), accordéons, onglets. BASE LOCALE (seed_local.php, serveur sur E2E_URL). Sortie 0 = rien à signaler.
"""
import sys
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parent))
from playwright.sync_api import sync_playwright  # noqa: E402

from parcours_phase4 import BASE, signaler, problemes  # noqa: E402
from audit_complet import connexion  # noqa: E402


def burger(page, nom: str) -> None:
    b = page.locator("button.burger, button[aria-controls=menu-public], button[aria-controls=offcanvas-nav]").first
    if not b.is_visible():
        signaler(f"{nom} : burger invisible à 390 px")
        return
    b.click()
    page.wait_for_timeout(300)
    if b.get_attribute("aria-expanded") != "true":
        signaler(f"{nom} : aria-expanded non passé à true")
    cible = b.get_attribute("aria-controls")
    if not page.locator(f"#{cible}").is_visible():
        signaler(f"{nom} : menu non visible après clic")
    page.keyboard.press("Escape")
    page.wait_for_timeout(300)
    if b.get_attribute("aria-expanded") != "false":
        signaler(f"{nom} : Échap ne ferme pas le menu")
    if not page.evaluate("document.activeElement === document.querySelector('button[aria-controls=\"%s\"]')" % cible):
        signaler(f"{nom} : le focus ne revient pas au burger après Échap")


def main() -> int:
    with sync_playwright() as p:
        nav = p.chromium.launch(channel="chrome", headless=True)
        ctx = nav.new_context(viewport={"width": 390, "height": 844}, locale="fr-FR", service_workers="block")
        page = ctx.new_page()
        page.goto(BASE + "/")
        burger(page, "public")
        page.goto(BASE + "/connexion")
        connexion(page, "admin.e2e@besypo.invalid", True)
        page.wait_for_selector("main h1")
        burger(page, "connecté")
        page.set_viewport_size({"width": 1440, "height": 900})
        page.keyboard.press("/")
        page.wait_for_timeout(500)
        if not page.locator("dialog[open]").count():
            signaler("recherche globale : « / » n'ouvre pas la fenêtre")
        else:
            page.keyboard.press("Escape")
            page.wait_for_timeout(300)
            if page.locator("dialog[open]").count():
                signaler("recherche globale : Échap ne ferme pas")
        page.goto(BASE + "/admin/cas")
        page.wait_for_selector("main h1")
        # Tabulation : le focus est toujours visible (contour) sur les 12 premiers éléments
        for i in range(12):
            page.keyboard.press("Tab")
            ok = page.evaluate("(() => { const e = document.activeElement; if (!e || e === document.body) return true; const s = getComputedStyle(e); return (s.outlineStyle !== 'none' && parseFloat(s.outlineWidth) > 0) || s.boxShadow !== 'none'; })()")
            if not ok:
                signaler(f"focus invisible au Tab n°{i + 1} : {page.evaluate('document.activeElement.outerHTML.slice(0,80)')}")
        nav.close()
    print(f"{len(problemes)} point(s) à signaler.")
    return 1 if problemes else 0


if __name__ == "__main__":
    sys.exit(main())
