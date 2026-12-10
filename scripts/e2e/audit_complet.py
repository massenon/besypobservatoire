"""
Audit navigateur COMPLET (Chrome réel, Playwright) : explore tous les écrans atteignables depuis les menus et les listes, pour chaque rôle
(public, pair, administrateur, super administrateur), aux 4 largeurs (1440, 1024, 768, 390).
Contrôles par page : statut HTTP, titre unique, un seul h1, hiérarchie des titres sans saut, canonical / Open Graph sur les pages indexables,
débordement horizontal, axe-core (WCAG 2.2 A/AA), cibles tactiles < 24 px, images sans alt ou sans dimensions, erreurs de console ;
puis vérification de TOUS les liens internes rencontrés (aucun 404 / 500 inattendu).
BASE LOCALE : seed_local.php (+ seed_phase7/8) puis serveur sur E2E_URL, puis ce script, enfin cleanup_local.php.
Usage : python scripts/e2e/audit_complet.py [public|pair|admin|super ...]   Sortie 0 = rien à signaler.
"""
import json
import re
import sys
from pathlib import Path
from urllib.parse import urldefrag, urlparse

sys.path.insert(0, str(Path(__file__).resolve().parent))
from playwright.sync_api import sync_playwright  # noqa: E402

from parcours_phase4 import AXE, BASE, LARGEURS, MDP, SORTIE, totp, SECRET_2FA  # noqa: E402

EXCLUS = re.compile(r"^/(deconnexion|storage|livewire|exports/|pieces-jointes/|verification-email/|sw\.js|build/|images/|invitation/|logout)")
MAX_PAGES = int(__import__("os").environ.get("AUDIT_MAX", "45"))
problemes: list[str] = []
liens_vus: dict[str, str] = {}

ROLES = {
    "public": (None, False, ["/", "/connexion", "/inscription", "/hors-ligne", "/mot-de-passe-oublie", "/robots.txt", "/sitemap.xml", "/page-inexistante"]),
    "pair": ("pair.a.e2e@besypo.invalid", False, ["/tableau-de-bord"]),
    "admin": ("admin.e2e@besypo.invalid", True, ["/tableau-de-bord"]),
    "super": ("super.e2e@besypo.invalid", True, ["/tableau-de-bord"]),
}


def signaler(msg: str) -> None:
    problemes.append(msg)
    print("  !!", msg, flush=True)


def connexion(page, email: str, df: bool) -> None:
    page.goto(f"{BASE}/connexion")
    page.fill("input[name=email]", email)
    page.fill("input[name=password]", MDP)
    page.click("button[type=submit]")
    if df:
        page.wait_for_url("**/double-facteur")
        page.fill("input[name=code]", totp(SECRET_2FA))
        page.click("button[type=submit]")
    page.wait_for_url("**/tableau-de-bord", timeout=30000)


JS_STRUCT = """() => {
  const h = [...document.querySelectorAll('h1,h2,h3,h4,h5,h6')].filter(e => e.offsetParent !== null || getComputedStyle(e).position === 'fixed');
  const niveaux = h.map(e => +e.tagName[1]);
  const sauts = [];
  for (let i = 1; i < niveaux.length; i++) if (niveaux[i] - niveaux[i-1] > 1) sauts.push(h[i-1].tagName + '>' + h[i].tagName + ' « ' + h[i].textContent.trim().slice(0, 40) + ' »');
  const petits = [...document.querySelectorAll('a[href],button,input:not([type=hidden]),select,textarea,[role=button],[role=tab]')]
    .filter(e => e.offsetParent !== null && !e.disabled)
    .map(e => [e, e.getBoundingClientRect()])
    .filter(([e, r]) => r.width > 0 && (r.width < 24 || r.height < 24))
    .filter(([e]) => !(e.tagName === 'A' && e.closest('p,li,td,dd') && getComputedStyle(e).display === 'inline'))
    .map(([e, r]) => e.tagName.toLowerCase() + '[' + Math.round(r.width) + 'x' + Math.round(r.height) + '] ' + (e.getAttribute('aria-label') || e.textContent || e.name || '').trim().slice(0, 30));
  const imgs = [...document.images].filter(i => !i.hasAttribute('alt') || ((!i.width && !i.getAttribute('width')) )).map(i => i.getAttribute('src'));
  return {
    h1: h.filter(e => e.tagName === 'H1').length, sauts, petits: petits.slice(0, 6), imgs,
    titre: document.title, canonical: document.querySelector('link[rel=canonical]')?.href || null,
    og: !!document.querySelector('meta[property="og:title"]'), robots: document.querySelector('meta[name=robots]')?.content || null,
    lang: document.documentElement.lang, viewport: !!document.querySelector('meta[name=viewport]'),
    liens: [...document.querySelectorAll('a[href]')].map(a => a.getAttribute('href')),
    sansNom: [...document.querySelectorAll('button,a[href]')].filter(e => e.offsetParent !== null && !(e.textContent.trim() || e.getAttribute('aria-label') || e.getAttribute('title') || e.querySelector('img[alt]:not([alt=""])'))).length,
  };
}"""

JS_AXE = "axe.run(document, {runOnly: {type: 'tag', values: ['wcag2a','wcag2aa','wcag21a','wcag21aa','wcag22aa']}}).then(r => r.violations.map(v => ({id: v.id, impact: v.impact, n: v.nodes.length, ex: v.nodes[0].target.join(' ')})))"


def auditer(page, chemin: str, erreurs_console: list[str]) -> list[str]:
    rep = page.goto(BASE + chemin, wait_until="load")
    statut = rep.status if rep else 0
    if chemin == "/page-inexistante":
        if statut != 404:
            signaler(f"{chemin} : attendu 404, reçu {statut}")
    elif statut >= 400:
        signaler(f"{chemin} : HTTP {statut}")
    if chemin.endswith((".txt", ".xml")) or statut >= 400:
        return []
    page.wait_for_timeout(500)
    s = None
    for (l, h) in LARGEURS:
        page.set_viewport_size({"width": l, "height": h})
        page.wait_for_timeout(200)
        if page.evaluate("document.documentElement.scrollWidth > document.documentElement.clientWidth + 1"):
            signaler(f"{chemin} : débordement horizontal à {l}px")
        if l in (1440, 390):
            s = page.evaluate(JS_STRUCT)
            if s["petits"]:
                signaler(f"{chemin} @{l}px : cibles < 24 px : {s['petits']}")
            page.evaluate(AXE)
            for v in page.evaluate(JS_AXE):
                signaler(f"{chemin} @{l}px : axe {v['id']} ({v['impact']}, {v['n']}) ex. {v['ex']}")
    page.set_viewport_size({"width": 1440, "height": 900})
    if s["h1"] != 1:
        signaler(f"{chemin} : {s['h1']} h1")
    if s["sauts"]:
        signaler(f"{chemin} : saut de niveau de titre {s['sauts']}")
    if not s["titre"] or len(s["titre"]) > 70:
        signaler(f"{chemin} : titre « {s['titre']} »")
    if s["lang"] != "fr" or not s["viewport"]:
        signaler(f"{chemin} : lang={s['lang']} viewport={s['viewport']}")
    if s["imgs"]:
        signaler(f"{chemin} : images sans alt ou sans largeur : {s['imgs']}")
    if s["sansNom"]:
        signaler(f"{chemin} : {s['sansNom']} bouton(s)/lien(s) sans nom accessible")
    if chemin == "/" and not (s["canonical"] and s["og"]):
        signaler("/ : canonical ou Open Graph manquant")
    if "noindex" not in (s["robots"] or "") and chemin not in ("/",) and not chemin.startswith("/robots"):
        signaler(f"{chemin} : page non indexable sans noindex ({s['robots']})")
    suivre = []
    for href in s["liens"]:
        if not href or href.startswith(("mailto:", "tel:", "javascript:", "#")):
            continue
        u = urlparse(urldefrag(href)[0])
        if u.netloc and u.netloc != urlparse(BASE).netloc:
            continue
        p = u.path + (("?" + u.query) if u.query else "")
        if p and not EXCLUS.match(p):
            suivre.append(p)
    return suivre


def explorer(p, role: str) -> None:
    email, df, depart = ROLES[role]
    print(f"=== {role}", flush=True)
    nav = p.chromium.launch(channel="chrome", headless=True)
    ctx = nav.new_context(viewport={"width": 1440, "height": 900}, locale="fr-FR", service_workers="block")
    ctx.set_default_timeout(30000)
    page = ctx.new_page()
    erreurs: list[str] = []
    page.on("console", lambda m: erreurs.append(m.text) if m.type == "error" else None)
    page.on("pageerror", lambda e: erreurs.append(f"JS: {e}"))
    if email:
        connexion(page, email, df)
    file = list(depart)
    vus: set[str] = set()
    n = 0
    while file and n < MAX_PAGES:
        chemin = file.pop(0)
        base = re.sub(r"\?.*", "", chemin)
        # une seule page par « modèle » d'URL (identifiants normalisés) pour couvrir tous les écrans sans répéter les fiches
        modele = re.sub(r"/[0-9A-Za-z]{26}(?=/|$)", "/{id}", base)
        if modele in vus or chemin in vus:
            continue
        vus.add(modele)
        vus.add(chemin)
        n += 1
        erreurs.clear()
        print(f"[{role}] {chemin}", flush=True)
        try:
            suite = auditer(page, chemin, erreurs)
        except Exception as e:  # noqa: BLE001
            signaler(f"{chemin} : exception {str(e)[:160]}")
            continue
        for e in erreurs:
            if "404" in e and chemin == "/page-inexistante":
                continue
            signaler(f"{chemin} : console : {e[:160]}")
        for s in suite:
            liens_vus.setdefault(s, chemin)
            if s not in vus and re.sub(r"/[0-9A-Za-z]{26}(?=/|$)", "/{id}", re.sub(r"\?.*", "", s)) not in vus:
                file.append(s)
    # liens vus : statut via la session du rôle
    for lien, source in list(liens_vus.items()):
        if lien in vus:
            continue
        try:
            r = ctx.request.get(BASE + lien, max_redirects=5)
            if r.status >= 400:
                signaler(f"lien cassé {lien} (depuis {source}) : HTTP {r.status}")
        except Exception as e:  # noqa: BLE001
            signaler(f"lien {lien} : {str(e)[:100]}")
    liens_vus.clear()
    print(f"[{role}] {n} pages explorées", flush=True)
    nav.close()


def main() -> int:
    roles = sys.argv[1:] or list(ROLES)
    with sync_playwright() as p:
        for r in roles:
            explorer(p, r)
    (SORTIE / "audit_complet.json").write_text(json.dumps(problemes, ensure_ascii=False, indent=1), encoding="utf-8")
    print(f"\n{len(problemes)} point(s) à signaler.")
    return 1 if problemes else 0


if __name__ == "__main__":
    sys.exit(main())
