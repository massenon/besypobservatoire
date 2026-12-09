"""Mesure du LCP et du CLS du tableau de bord (mobile 390 px, Chrome réel) sur le jeu volumineux de mesures_tableau_bord.php. BASE LOCALE.
Trois chargements par rôle (le premier réchauffe OPcache et les caches de modèles). Serveur de développement `artisan serve` : sans OPcache ni
compression, donc plutôt pessimiste par rapport à la production."""
import sys
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parent))
from playwright.sync_api import sync_playwright  # noqa: E402

from parcours_phase4 import BASE  # noqa: E402
from parcours_phase8 import connexion_complete  # noqa: E402

SONDE = """window.__m={lcp:0,cls:0};new PerformanceObserver(l=>{for(const e of l.getEntries())window.__m.lcp=e.startTime}).observe({type:'largest-contentful-paint',buffered:true});new PerformanceObserver(l=>{for(const e of l.getEntries())if(!e.hadRecentInput)window.__m.cls+=e.value}).observe({type:'layout-shift',buffered:true});"""

with sync_playwright() as p:
    b = p.chromium.launch(channel="chrome", headless=True)
    for nom, email, df in [("administrateur", "admin.e2e@besypo.invalid", True), ("pair très chargé", "pair.a.e2e@besypo.invalid", False)]:
        c = b.new_context(viewport={"width": 390, "height": 844}, device_scale_factor=2, is_mobile=True, locale="fr-FR")
        pg = c.new_page()
        connexion_complete(pg, email, df)
        pg.add_init_script(SONDE)
        resultats = []
        for _ in range(3):
            pg.goto(f"{BASE}/tableau-de-bord")
            pg.wait_for_selector("h1")
            pg.wait_for_timeout(2500)
            m = pg.evaluate("window.__m")
            nav = pg.evaluate("(() => { const n = performance.getEntriesByType('navigation')[0]; return Math.round(n.responseStart); })()")
            resultats.append((m["lcp"], m["cls"], nav))
        print(nom, " | ".join(f"LCP {l:.0f} ms, CLS {s:.3f}, TTFB {t} ms" for l, s, t in resultats))
        c.close()
    b.close()
