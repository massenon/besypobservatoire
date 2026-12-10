"""
Parcours navigateur de la phase 9 (Chrome réel, Playwright) : PWA (manifeste, service worker, hors connexion, invitation d'installation,
vidage des caches à la déconnexion), AUCUN cache de page privée, aucune ressource tierce, compression, SEO (balises), axe-core A/AA et
débordement aux 4 largeurs sur les écrans publics, hors connexion et connectés.
BASE LOCALE : baseline.php > storage/e2e/baseline.json, seed_local.php, seed_phase7.php, seed_phase8.php ; serveur (Apache de test ou
`php -S`) sur E2E_URL (défaut http://127.0.0.1:8765) ; ce script ; cleanup_local.php. Sortie 0 = rien à signaler.
"""
import re
import sys
from pathlib import Path
from urllib.parse import urlparse

sys.path.insert(0, str(Path(__file__).resolve().parent))
from playwright.sync_api import sync_playwright  # noqa: E402

from parcours_phase4 import BASE, controles, problemes, signaler  # noqa: E402
from parcours_phase8 import connexion_complete  # noqa: E402

PUBLIC_OK = re.compile(r"^/(build/assets/|images/ganho/|favicon\.ico$|hors-ligne$)")

JS_CACHES = """async () => {
  const out = {};
  for (const nom of await caches.keys()) {
    const c = await caches.open(nom);
    out[nom] = (await c.keys()).map(r => new URL(r.url).pathname);
  }
  return out;
}"""


def etat_caches(page) -> dict[str, list[str]]:
    return page.evaluate(JS_CACHES)


def verifier_caches(page, contexte: str) -> int:
    """Aucune page privée en cache : seuls les fichiers versionnés, les images publiques et la page hors connexion sont admis."""
    total = 0
    for nom, urls in etat_caches(page).items():
        if not nom.startswith("besypo-"):
            signaler(f"{contexte} : cache inattendu « {nom} »")
        for u in urls:
            total += 1
            if not PUBLIC_OK.match(u):
                signaler(f"{contexte} : URL non publique en cache : {u}")
    return total


def attendre_sw(page) -> None:
    page.evaluate("navigator.serviceWorker.ready.then(() => true)")
    page.wait_for_function("!!navigator.serviceWorker.controller", timeout=15000) if False else None


def main() -> int:
    erreurs: list[str] = []
    origine = urlparse(BASE).netloc
    externes: list[str] = []
    with sync_playwright() as p:
        nav = p.chromium.launch(channel="chrome", headless=True)
        ctx = nav.new_context(viewport={"width": 1440, "height": 900}, locale="fr-FR", service_workers="allow")
        ctx.set_default_timeout(30000)
        page = ctx.new_page()
        page.on("console", lambda m: erreurs.append(f"{page.url} : {m.text}") if m.type in ("error", "warning") else None)
        page.on("pageerror", lambda e: erreurs.append(f"{page.url} : {e}"))
        page.on("request", lambda r: externes.append(r.url) if urlparse(r.url).netloc not in (origine, "") and not r.url.startswith(("data:", "blob:")) else None)

        print("== Page publique : SEO, manifeste, compression")
        rep = page.goto(f"{BASE}/")
        page.wait_for_selector("h1")
        enc = rep.headers.get("content-encoding")
        print("   Content-Encoding du document :", enc)
        if enc not in ("br", "gzip"):
            signaler("le document HTML n'est pas compressé")
        if page.locator("link[rel=canonical]").count() != 1:
            signaler("canonical absent ou en double")
        if "//" in re.sub(r"^https?://", "", page.get_attribute("link[rel=canonical]", "href") or ""):
            signaler("canonical avec double barre oblique")
        if page.locator("meta[property='og:image']").count() != 1 or page.locator("script[type='application/ld+json']").count() != 1:
            signaler("Open Graph ou JSON-LD manquant sur l'accueil")
        manifeste = page.evaluate("fetch(document.querySelector('link[rel=manifest]').href).then(r => r.json())")
        if manifeste.get("start_url") != "/" or len(manifeste.get("icons", [])) < 3:
            signaler("manifeste inattendu")
        controles(page, "accueil")

        print("== Service worker : enregistrement et mise en cache")
        page.evaluate("navigator.serviceWorker.ready")
        page.reload()
        page.wait_for_function("!!navigator.serviceWorker.controller")
        n = verifier_caches(page, "après la page publique")
        print("   entrées en cache :", n)
        if n < 4:
            signaler("la coquille publique (page hors connexion, CSS, polices) n'est pas préchargée")
        if "/hors-ligne" not in sum(etat_caches(page).values(), []):
            signaler("la page hors connexion n'est pas en cache")

        print("== Écrans de connexion : pas d'invitation d'installation, noindex")
        page.goto(f"{BASE}/connexion")
        if page.locator("[data-testid=installer]").count():
            signaler("l'invitation d'installation apparaît sur la page de connexion")
        if page.get_attribute("meta[name=robots]", "content") != "noindex, nofollow":
            signaler("la page de connexion n'est pas noindex")
        controles(page, "connexion")

        print("== Pair : parcours des pages privées puis contrôle des caches")
        connexion_complete(page, "pair.a.e2e@besypo.invalid", False)
        for chemin in ("/tableau-de-bord", "/pair/cas", "/pair/victimes", "/pair/rapports", "/messages", "/notifications"):
            page.goto(f"{BASE}{chemin}")
            page.wait_for_selector("main h1")
        page.goto(f"{BASE}/tableau-de-bord")
        page.wait_for_selector("main h1")
        verifier_caches(page, "après navigation privée")
        controles(page, "tableau de bord pair")

        print("== Hors connexion : repli sur la page publique, jamais sur une page privée")
        ctx.set_offline(True)
        page.goto(f"{BASE}/pair/cas")
        page.wait_for_selector("h1")
        titre = page.inner_text("h1")
        print("   titre hors connexion :", titre)
        if "pas connecté" not in titre:
            signaler("la page hors connexion n'est pas servie")
        if "Cas" in page.inner_text("main") and "dossiers" not in page.inner_text("main"):
            signaler("contenu privé visible hors connexion")
        controles(page, "hors connexion")
        ctx.set_offline(False)

        print("== Invitation d'installation (événement simulé)")
        page.goto(f"{BASE}/tableau-de-bord")
        page.evaluate("localStorage.removeItem('bp_install_ferme')")
        page.evaluate("""() => { const e = new Event('beforeinstallprompt', {cancelable: true}); e.prompt = () => { window.__invite = (window.__invite||0)+1; }; e.userChoice = Promise.resolve({outcome: 'dismissed'}); window.dispatchEvent(e); }""")
        page.wait_for_selector("[data-testid=installer]", state="visible", timeout=40000)
        if page.evaluate("getComputedStyle(document.querySelector('[data-testid=installer]')).position") != "fixed":
            signaler("l'invitation n'est pas flottante")
        controles(page, "invitation d'installation visible")
        page.click("[data-testid=installer-plus-tard]")
        page.wait_for_selector("[data-testid=installer]", state="hidden")
        page.reload()
        page.evaluate("""() => { const e = new Event('beforeinstallprompt', {cancelable: true}); e.prompt = () => {}; e.userChoice = Promise.resolve({outcome: 'dismissed'}); window.dispatchEvent(e); }""")
        page.wait_for_timeout(1500)
        if page.locator("[data-testid=installer]:visible").count():
            signaler("l'invitation réapparaît juste après « Plus tard »")

        print("== Déconnexion : caches vidés puis coquille publique reconstituée")
        # Témoin : une entrée déposée dans un cache doit avoir disparu après la déconnexion.
        page.evaluate("caches.open('besypo-temoin').then(c => c.put('/temoin-prive', new Response('x')))")
        if "/temoin-prive" not in sum(etat_caches(page).values(), []):
            signaler("le témoin n'a pas pu être déposé en cache")
        page.click("summary[aria-haspopup=menu]")
        page.click("form[data-logout] button[type=submit]")
        page.wait_for_url(re.compile(r".*/(connexion|)$"), timeout=20000)
        page.wait_for_timeout(2500)
        total = verifier_caches(page, "après la déconnexion")
        print("   entrées en cache après déconnexion :", total)
        if "besypo-temoin" in etat_caches(page) or "/temoin-prive" in sum(etat_caches(page).values(), []):
            signaler("le cache n'a pas été vidé à la déconnexion")
        page.goto(f"{BASE}/tableau-de-bord")
        if "/connexion" not in page.url:
            signaler("la page privée reste accessible après la déconnexion")

        nav.close()

    for u in externes:
        signaler("requête tierce : " + u)
    erreurs = [e for e in erreurs if "favicon" not in e]
    for e in erreurs:
        signaler("console : " + e)
    print("PROBLÈMES :", len(problemes))
    return 1 if problemes else 0


if __name__ == "__main__":
    sys.exit(main())
