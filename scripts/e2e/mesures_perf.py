"""Mesures de performance d'une page connectée (LCP, CLS, poids CSS/JS) quand Lighthouse ne peut pas tracer la page (NO_NAVSTART). BASE LOCALE."""
import sys
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parent))
from playwright.sync_api import sync_playwright  # noqa: E402

from parcours_phase4 import BASE, connexion  # noqa: E402

with sync_playwright() as p:
    b = p.chromium.launch(channel="chrome")
    c = b.new_context(viewport={"width": 390, "height": 844}, device_scale_factor=2, is_mobile=True)
    pg = c.new_page()
    connexion(pg, "admin.e2e@besypo.invalid", deux_facteurs=True)
    pg.add_init_script("""window.__m={lcp:0,cls:0};new PerformanceObserver(l=>{for(const e of l.getEntries())window.__m.lcp=e.startTime}).observe({type:'largest-contentful-paint',buffered:true});new PerformanceObserver(l=>{for(const e of l.getEntries())if(!e.hadRecentInput)window.__m.cls+=e.value}).observe({type:'layout-shift',buffered:true});""")
    tailles = {}
    pg.on("response", lambda r: tailles.__setitem__(r.url, (r.headers.get("content-type", ""), len(r.body()) if r.ok else 0)))
    pg.goto(f"{BASE}/admin/pairs")
    pg.wait_for_selector("h1")
    pg.wait_for_timeout(2500)
    m = pg.evaluate("window.__m")
    css = sum(v[1] for k, v in tailles.items() if k.endswith(".css"))
    js = sum(v[1] for k, v in tailles.items() if k.endswith(".js") or "livewire" in k)
    print(f"LCP {m['lcp']:.0f} ms, CLS {m['cls']:.3f}, CSS {css/1024:.0f} Ko brut, JS {js/1024:.0f} Ko brut")
    b.close()
