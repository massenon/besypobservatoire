"""
Parcours navigateur de la phase 8 (Chrome réel, Playwright) : tableau de bord administrateur et pair (compteurs = listes, alertes,
graphique Chart.js chargé à la demande, tableau alternatif), recherche globale (touche « / », périmètre, Échap, focus), masquage rapide
avec la fenêtre ouverte, axe-core A/AA et débordement aux 4 largeurs.
BASE LOCALE : baseline.php > storage/e2e/baseline.json, seed_local.php, seed_phase7.php, seed_phase8.php, serveur sur 8765, ce script, cleanup_local.php.
Sortie 0 = rien à signaler.
"""
import json
import re
import sys
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parent))
from playwright.sync_api import sync_playwright  # noqa: E402

from parcours_phase4 import AXE, BASE, MDP, RACINE, controles, problemes, signaler, totp, SECRET_2FA  # noqa: E402


def connexion_complete(page, email: str, deux_facteurs: bool) -> None:
    page.goto(f"{BASE}/connexion")
    page.fill("input[name=email]", email)
    page.fill("input[name=password]", MDP)
    page.click("button[type=submit]")
    if deux_facteurs:
        page.wait_for_url("**/double-facteur")
        page.fill("input[name=code]", totp(SECRET_2FA))
        page.click("button[type=submit]")
    page.wait_for_url("**/tableau-de-bord", timeout=15000)


def kpis(page) -> dict[str, tuple[int, str]]:
    return page.evaluate("""() => Object.fromEntries([...document.querySelectorAll('[data-kpi]')].map(e => [e.dataset.kpi, [parseInt(e.querySelector('.kpi-value').textContent.replace(/\\D/g, '')), e.getAttribute('href')]]))""")


def total_liste(page, href: str) -> int | None:
    page.goto(BASE + href if href.startswith("/") else href)
    page.wait_for_selector("main h1")
    page.wait_for_selector("p[role=status]:has-text('résultat')", timeout=15000)
    m = re.search(r"(\d[\d\s  ]*)\s+résultat", page.inner_text("p[role=status]:has-text('résultat')"))
    return int(re.sub(r"\D", "", m.group(1))) if m else None


def axe_ouvert(page, nom: str) -> None:
    page.evaluate(AXE)
    res = page.evaluate("axe.run(document, {runOnly: {type: 'tag', values: ['wcag2a','wcag2aa','wcag21a','wcag21aa']}}).then(r => r.violations.map(v => ({id: v.id, impact: v.impact, n: v.nodes.length, ex: v.nodes[0].target.join(' ')})))")
    for v in res:
        signaler(f"{nom} : axe {v['id']} ({v['impact']}, {v['n']} nœud(s)) ex. {v['ex']}")


def main() -> int:
    erreurs: list[str] = []
    donnees = json.loads((RACINE / "storage" / "e2e" / "phase8.json").read_text(encoding="utf-8"))
    with sync_playwright() as p:
        nav = p.chromium.launch(channel="chrome", headless=True)

        def contexte():
            c = nav.new_context(viewport={"width": 1440, "height": 900}, locale="fr-FR")
            c.set_default_timeout(30000)
            pg = c.new_page()
            pg.on("console", lambda m: erreurs.append(f"{pg.url} : {m.text}") if m.type in ("error", "warning") else None)
            pg.on("pageerror", lambda e: erreurs.append(f"{pg.url} : {e}"))
            return c, pg

        ca, admin = contexte()
        cp, pair = contexte()
        cs, sup = contexte()

        print("== Administrateur : tableau de bord")
        connexion_complete(admin, "admin.e2e@besypo.invalid", True)
        charge_chart = []
        admin.on("request", lambda r: charge_chart.append(r.url) if "/build/assets/auto-" in r.url else None)
        admin.goto(f"{BASE}/tableau-de-bord")
        admin.wait_for_selector("h1:has-text('Bonjour')")
        admin.locator("[data-testid=graphique-mois]").scroll_into_view_if_needed()  # chargé seulement quand il entre dans la fenêtre
        admin.wait_for_selector("[data-testid=graphique-mois] canvas")
        admin.wait_for_timeout(1500)
        if not charge_chart:
            signaler("Chart.js n'a pas été chargé pour le graphique des cas par mois")
        if not admin.evaluate("() => { const c = document.querySelector('[data-testid=graphique-mois] canvas'); return !!c && c.width > 0 && c.height > 0; }"):
            signaler("le canevas du graphique est vide")
        controles(admin, "tableau de bord admin")
        admin.set_viewport_size({"width": 360, "height": 740})
        admin.wait_for_timeout(250)
        if admin.evaluate("document.documentElement.scrollWidth > document.documentElement.clientWidth + 1"):
            signaler("tableau de bord admin : débordement horizontal à 360px")
        admin.set_viewport_size({"width": 1440, "height": 900})
        valeurs = kpis(admin)
        for cle in ("victimes", "cas-ouverts", "cas-en-cours", "cas-clos", "a-relancer"):
            if cle not in valeurs:
                signaler(f"indicateur absent : {cle}")
                continue
            n, href = valeurs[cle]
            t = total_liste(admin, href)
            print(f"   {cle}: tableau de bord {n}, liste {t}")
            if t != n:
                signaler(f"compteur « {cle} » = {n} mais la liste affiche {t}")
        admin.goto(f"{BASE}/tableau-de-bord")
        admin.wait_for_selector("[data-testid=graphique-mois]")
        admin.click("summary:has-text('Voir les valeurs sous forme de tableau')")
        if admin.locator("[data-testid=tableau-mois] tbody tr").count() != 12:
            signaler("le tableau alternatif du graphique n'a pas 12 lignes")
        for alerte in ("sans-suivi", "droits-echus", "droits-proches", "sans-2fa"):
            if not admin.locator(f"[data-alerte={alerte}]").count():
                signaler(f"alerte absente : {alerte}")
        if "Sans Facteur" in admin.inner_text("[data-alerte=sans-2fa]"):
            signaler("un administrateur simple voit le nom des administrateurs sans 2FA")
        admin.click("[data-testid=actualiser]")
        admin.wait_for_selector(".bp-toast--success:has-text('Indicateurs actualisés')")

        print("== Super administrateur : noms des comptes sans 2FA")
        connexion_complete(sup, "super.e2e@besypo.invalid", True)
        sup.goto(f"{BASE}/tableau-de-bord")
        sup.wait_for_selector("[data-alerte=sans-2fa]")
        if "Sans Facteur" not in sup.inner_text("[data-alerte=sans-2fa]"):
            signaler("le super administrateur ne voit pas le nom de l'administrateur sans 2FA")

        print("== Pair A : tableau de bord limité à son périmètre")
        connexion_complete(pair, "pair.a.e2e@besypo.invalid", False)
        pair.goto(f"{BASE}/tableau-de-bord")
        pair.wait_for_selector("h1:has-text('Bonjour')")
        controles(pair, "tableau de bord pair")
        if pair.locator("[data-testid=graphique-mois]").count() or pair.locator("[data-kpi=pairs-actifs]").count():
            signaler("le pair voit un graphique ou un total d'administration")
        valeurs = kpis(pair)
        for cle in ("victimes", "cas-ouverts", "cas-en-cours", "a-relancer"):
            n, href = valeurs[cle]
            t = total_liste(pair, href)
            print(f"   {cle}: tableau de bord {n}, liste {t}")
            if t != n:
                signaler(f"pair : compteur « {cle} » = {n} mais la liste affiche {t}")
        pair.goto(f"{BASE}/tableau-de-bord")
        if not pair.locator("[data-testid=derniers-suivis] li").count():
            signaler("le pair ne voit pas ses derniers suivis")

        print("== Recherche globale : touche « / », périmètre, Échap, focus")
        pair.goto(f"{BASE}/tableau-de-bord")
        pair.wait_for_selector("[data-testid=ouvrir-recherche]")
        pair.keyboard.press("/")
        pair.wait_for_selector("dialog#recherche-globale[open]")
        if pair.evaluate("document.activeElement.id") != "recherche-globale-champ":
            signaler("le champ de recherche n'a pas le focus à l'ouverture")
        pair.keyboard.type("CAS-", delay=40)
        pair.wait_for_selector("[data-testid=resultats-recherche]")
        pair.wait_for_selector("#recherche-globale ul.dsh-liste a")
        liens = pair.locator("#recherche-globale ul.dsh-liste a").all_inner_texts()
        if not liens:
            signaler("aucun résultat de recherche pour CAS-")
        for numero in donnees["numeros_pair_b"]:
            if numero in pair.inner_text("#recherche-globale"):
                signaler("la recherche du pair A expose un cas du pair B : " + numero)
        if pair.locator("#recherche-globale h3:has-text('Pairs éducateurs')").count():
            signaler("le pair voit la famille « Pairs éducateurs »")
        pair.keyboard.type("/", delay=20)  # une barre oblique tapée dans le champ ne doit rien rouvrir ni casser
        pair.fill("#recherche-globale-champ", "CAS-2026")
        pair.wait_for_timeout(700)
        for (l, h) in [(1440, 900), (390, 844)]:
            pair.set_viewport_size({"width": l, "height": h})
            pair.wait_for_timeout(250)
            dep = pair.evaluate("() => { const d = document.querySelector('#recherche-globale'); return d.scrollWidth > d.clientWidth + 1; }")
            if dep:
                signaler(f"la fenêtre de recherche déborde à {l}px")
            axe_ouvert(pair, f"recherche ouverte @{l}px")
        pair.set_viewport_size({"width": 1440, "height": 900})
        pair.screenshot(path=str(RACINE / "storage" / "e2e" / "recherche_ouverte.png"))
        pair.keyboard.press("Escape")
        pair.wait_for_selector("dialog#recherche-globale", state="hidden")
        pair.wait_for_timeout(300)  # l'événement « close » est traité après la fermeture
        if pair.evaluate("document.activeElement.tagName") != "H1":
            signaler("ouverte par « / », le focus doit revenir à l'élément qui l'avait (le titre de la page)")
        pair.click("[data-testid=ouvrir-recherche]")
        pair.wait_for_selector("dialog#recherche-globale[open]")
        pair.keyboard.press("Escape")
        pair.wait_for_selector("dialog#recherche-globale", state="hidden")
        pair.wait_for_timeout(300)
        if pair.evaluate("document.activeElement.dataset.testid") != "ouvrir-recherche":
            signaler("ouverte par le bouton, le focus ne revient pas au bouton de recherche après Échap")
        pair.goto(f"{BASE}/pair/cas")
        pair.wait_for_selector("main h1")
        pair.fill("input[type=search]", "x")
        pair.keyboard.press("/")
        if pair.locator("dialog#recherche-globale[open]").count():
            signaler("la touche « / » ouvre la recherche pendant une saisie")

        print("== Administrateur : recherche d'un pair")
        admin.goto(f"{BASE}/tableau-de-bord")
        admin.click("[data-testid=ouvrir-recherche]")
        admin.wait_for_selector("dialog#recherche-globale[open]")
        admin.fill("#recherche-globale-champ", "Paire")
        admin.wait_for_selector("#recherche-globale h3:has-text('Pairs éducateurs')")

        print("== Masquage rapide avec la recherche ouverte")
        admin.keyboard.press("Alt+Shift+M")
        if admin.locator("dialog[open]").count():
            signaler("une fenêtre reste ouverte après le masquage rapide")
        admin.wait_for_url("**/verrouillage", timeout=15000)

        ca.close()
        cp.close()
        cs.close()
        nav.close()

    erreurs = [e for e in erreurs if "favicon" not in e]
    for e in erreurs:
        signaler("console : " + e)
    print("PROBLÈMES :", len(problemes))
    return 1 if problemes else 0


if __name__ == "__main__":
    sys.exit(main())
