"""
Parcours navigateur de la phase 4 (Chrome réel, Playwright) avec contrôle d'accessibilité axe-core, débordement horizontal aux
4 largeurs et suivi des erreurs de console. BASE LOCALE : lancer d'abord `php scripts/e2e/seed_local.php` et le serveur
(`php artisan serve --port=8765`), puis `python scripts/e2e/parcours_phase4.py`, enfin `php scripts/e2e/cleanup_local.php <baseline.json>`.
Codes de sortie : 0 = rien à signaler, 1 = violation axe, débordement, erreur de console ou étape en échec.
"""
import base64
import hashlib
import hmac
import os
import struct
import sys
import time
import zlib
from pathlib import Path

from playwright.sync_api import sync_playwright

BASE = os.environ.get("E2E_URL", "http://127.0.0.1:8765")
MDP = os.environ.get("E2E_MDP", "Parcours-Local-Solide-2026!")
RACINE = Path(__file__).resolve().parents[2]
AXE = (RACINE / "node_modules" / "axe-core" / "axe.min.js").read_text(encoding="utf-8")
LARGEURS = [(1440, 900), (1024, 768), (768, 1024), (390, 844)]
SORTIE = Path(os.environ.get("E2E_OUT", str(RACINE / "storage" / "e2e")))
SORTIE.mkdir(parents=True, exist_ok=True)
SECRET_2FA = "JBSWY3DPEHPK3PXP"  # même secret que UserFactory::avecDoubleFacteur (données synthétiques)

problemes: list[str] = []


def totp(secret: str) -> str:
    cle = base64.b32decode(secret)
    compteur = struct.pack(">Q", int(time.time()) // 30)
    h = hmac.new(cle, compteur, hashlib.sha1).digest()
    o = h[-1] & 15
    return f"{(struct.unpack('>I', h[o:o + 4])[0] & 0x7FFFFFFF) % 1000000:06d}"


def png(chemin: Path) -> Path:
    """Petite image PNG valide générée sans dépendance."""
    def bloc(t: bytes, d: bytes) -> bytes:
        c = struct.pack(">I", len(d)) + t + d
        return c + struct.pack(">I", zlib.crc32(t + d) & 0xFFFFFFFF)
    brut = b"".join(b"\x00" + bytes([200, 120, 40]) * 24 for _ in range(24))
    chemin.write_bytes(b"\x89PNG\r\n\x1a\n" + bloc(b"IHDR", struct.pack(">IIBBBBB", 24, 24, 8, 2, 0, 0, 0)) + bloc(b"IDAT", zlib.compress(brut)) + bloc(b"IEND", b""))
    return chemin


def signaler(msg: str) -> None:
    problemes.append(msg)
    print("  !!", msg)


def controles(page, nom: str, axe: bool = True) -> None:
    """Axe-core (WCAG 2.x A/AA) puis débordement horizontal aux 4 largeurs."""
    for (l, h) in LARGEURS:
        page.set_viewport_size({"width": l, "height": h})
        page.wait_for_timeout(250)
        deborde = page.evaluate("document.documentElement.scrollWidth > document.documentElement.clientWidth + 1")
        if deborde:
            signaler(f"{nom} : débordement horizontal à {l}px")
        if axe and l in (1440, 390):
            page.evaluate(AXE)
            res = page.evaluate("axe.run(document, {runOnly: {type: 'tag', values: ['wcag2a','wcag2aa','wcag21a','wcag21aa']}}).then(r => r.violations.map(v => ({id: v.id, impact: v.impact, n: v.nodes.length, ex: v.nodes[0].target.join(' ')})))")
            for v in res:
                signaler(f"{nom} @{l}px : axe {v['id']} ({v['impact']}, {v['n']} nœud(s)) ex. {v['ex']}")
    page.set_viewport_size({"width": 1440, "height": 900})
    page.screenshot(path=str(SORTIE / (nom.replace(' ', '_').replace('/', '-') + ".png")), full_page=False)


def connexion(page, email: str, deux_facteurs: bool = False) -> None:
    page.goto(f"{BASE}/connexion")
    page.fill("input[name=email]", email)
    page.fill("input[name=password]", MDP)
    page.click("button[type=submit]")
    if deux_facteurs:
        page.wait_for_url("**/double-facteur")
        page.fill("input[name=code]", totp(SECRET_2FA))
        page.click("button[type=submit]")
    page.wait_for_url("**/tableau-de-bord", timeout=15000)


def deconnexion(page) -> None:
    page.goto(f"{BASE}/tableau-de-bord")
    page.locator("summary", has_text="").first.click()
    page.click("button[data-logout], form[data-logout] button")
    page.wait_for_url("**/connexion**", timeout=10000)


def confirmer_swal(page, champs: dict[str, str] | None = None, bouton: str | None = None) -> None:
    """Remplit puis valide une fenêtre SweetAlert2 (étape unique)."""
    page.wait_for_selector(".swal2-popup", state="visible")
    for nom, valeur in (champs or {}).items():
        el = page.locator(f".swal2-popup [data-nom='{nom}']")
        if el.get_attribute("type") == "checkbox":
            el.check()
        elif el.evaluate("e => e.tagName") == "SELECT":
            el.select_option(valeur)
        else:
            el.fill(valeur)
    page.locator(".swal2-confirm").click()
    page.wait_for_timeout(400)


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

        print("== Pair A : liste, enregistrement, fiche")
        connexion(page, "pair.a.e2e@besypo.invalid")
        page.goto(f"{BASE}/pair/victimes")
        page.wait_for_selector("text=Mes victimes")
        if page.locator("text=Fatou").count() or page.locator("td a.pair-nom").count() != 2:
            signaler(f"liste pair A : attendu 2 victimes (périmètre), trouvé {page.locator('td a.pair-nom').count()}")
        controles(page, "pair liste victimes")

        page.goto(f"{BASE}/pair/victimes/nouvelle")
        page.fill("#f-form\\.prenom", "Parcours")
        page.fill("#f-form\\.nom", "Navigateur")
        page.fill("#f-form\\.dateNaissance", "1992-03-04")
        controles(page, "pair formulaire etape1")
        page.click("button:has-text('Continuer')")
        page.wait_for_selector("text=Étape 2")
        page.fill("#f-form\\.telephone", "97000123")
        page.fill("#f-form\\.ville", "Cotonou")
        page.click("button:has-text('Continuer')")
        page.wait_for_selector("text=Texte de consentement")
        controles(page, "pair formulaire etape3 consentement")
        page.click("button:has-text('Continuer')")  # sans consentement : refus attendu
        try:
            page.wait_for_selector("text=Le consentement est obligatoire pour enregistrer cette personne.", timeout=8000)
        except Exception:
            signaler("message MSG-VIC-01 absent quand le consentement n'est pas coché")
        if page.locator("input[wire\\:model='consent']").is_checked():
            signaler("la case de consentement est pré-cochée")
        page.check("input[wire\\:model='consent']")
        page.select_option("#f-moyen", "oral")
        page.click("button:has-text('Continuer')")
        page.wait_for_selector("text=Étape 4")
        page.set_input_files("#f-docs", str(image))
        page.wait_for_timeout(1200)
        controles(page, "pair formulaire etape4 pieces")
        page.click("button:has-text('Continuer')")
        page.wait_for_selector("text=Étape 5")
        controles(page, "pair formulaire etape5 recap")
        page.click("button:has-text('Enregistrer la personne')")
        page.wait_for_url("**/pair/victimes/*", timeout=15000)
        page.wait_for_selector("text=Fiche VIC-")
        controles(page, "pair fiche resume")
        for onglet in ["Cas", "Consentements", "Pièces jointes", "Historique"]:
            page.click(f"[role=tab]:has-text('{onglet}')")
            page.wait_for_timeout(500)
            controles(page, f"pair fiche {onglet}")
        # téléchargement autorisé de la pièce
        page.click("[role=tab]:has-text('Pièces jointes')")
        page.wait_for_selector("a:has-text('Télécharger')")
        href = page.locator("a:has-text('Télécharger')").first.get_attribute("href")
        r = ctx.request.get(href)
        if r.status != 200 or r.headers.get("x-content-type-options") != "nosniff":
            signaler(f"téléchargement de pièce : statut {r.status}")
        url_fiche = page.url.split("?")[0]
        # URL d'une victime d'un autre pair = 404
        autre = None
        deconnexion(page)

        print("== Admin : toutes les victimes, confirmations SweetAlert2")
        connexion(page, "admin.e2e@besypo.invalid", deux_facteurs=True)
        page.goto(f"{BASE}/admin/victimes")
        page.wait_for_selector("text=Personnes accompagnées")
        controles(page, "admin liste victimes")
        page.goto(url_fiche.replace("/pair/", "/admin/"))
        page.wait_for_selector("text=Fiche VIC-")
        code = page.locator("h1").inner_text().replace("Fiche", "").strip()
        page.click("button:has-text('Changer de référent')")
        controles(page, "admin swal changer referent", axe=False)
        page.wait_for_selector(".swal2-popup")
        page.evaluate(AXE)
        viol = page.evaluate("axe.run(document.querySelector('.swal2-popup'), {runOnly: {type: 'tag', values: ['wcag2a','wcag2aa']}}).then(r => r.violations.map(v => v.id))")
        if viol:
            signaler(f"fenêtre SweetAlert2 : axe {viol}")
        if page.evaluate("document.activeElement.className").find("swal2-cancel") < 0:
            signaler("le focus initial de la confirmation n'est pas sur « Annuler »")
        page.keyboard.press("Escape")
        page.wait_for_timeout(300)
        if page.locator(".swal2-popup").count():
            signaler("Échap n'annule pas la confirmation")
        page.click("button:has-text('Changer de référent')")
        options = page.locator(".swal2-popup select option")
        confirmer_swal(page, {"cible": options.nth(1).get_attribute("value") or ""})
        page.wait_for_selector("text=Le pair référent est maintenant")
        # suppression N3
        page.click("button.bp-btn-danger:has-text('Supprimer')")
        page.wait_for_selector(".swal2-popup")
        controles(page, "admin swal suppression etape1", axe=False)
        confirmer_swal(page, {"motif": "Parcours de test", "mot": code, "comprends": "1"})
        page.wait_for_selector(".swal2-popup input[type=password]")
        confirmer_swal(page, {"motDePasse": MDP})
        page.wait_for_url("**/admin/victimes", timeout=15000)
        page.goto(f"{BASE}/admin/victimes?vue=corbeille")
        page.wait_for_selector(f"text={code}")
        controles(page, "admin corbeille")
        page.click(f"button:has-text('Restaurer la fiche {code}'), tr:has-text('{code}') button:has-text('Restaurer')")
        confirmer_swal(page)
        page.wait_for_selector("text=Fiche restaurée.")

        print("== Admin : référentiels, paramètres (5 onglets), pairs")
        page.goto(f"{BASE}/admin/referentiels")
        page.wait_for_selector("text=Référentiels")
        controles(page, "admin referentiels")
        page.click("button:has-text('Ajouter une catégorie')")
        page.fill("#f-libelle", "Catégorie parcours")
        page.click("dialog button[type=submit]")
        page.wait_for_selector("text=Catégorie parcours")
        controles(page, "admin referentiels apres ajout")
        page.click("tr:has-text('Catégorie parcours') button:has-text('Supprimer')")
        confirmer_swal(page)
        page.wait_for_timeout(600)
        for onglet in ["organisation", "securite", "conformite", "email", "maintenance"]:
            page.goto(f"{BASE}/admin/parametres?onglet={onglet}")
            page.wait_for_selector("h1:has-text('Paramètres')")
            page.wait_for_timeout(500)
            controles(page, f"admin parametres {onglet}")
        page.goto(f"{BASE}/admin/pairs")
        page.wait_for_selector("text=Pairs éducateurs")
        page.locator("td a.pair-nom").first.click()
        page.wait_for_selector("[role=tab]")
        controles(page, "admin fiche pair")
        page.goto(f"{BASE}/profil/securite")
        page.wait_for_selector("text=Photo de profil")
        controles(page, "profil securite photo")
        deconnexion(page)

        print("== Pair B : accès croisé")
        connexion(page, "pair.b.e2e@besypo.invalid")
        rep = page.goto(url_fiche)
        if rep is None or rep.status != 404:
            signaler(f"pair B sur la fiche d'un autre pair : statut {rep.status if rep else '?'} au lieu de 404")
        rep = page.goto(f"{BASE}/admin/victimes")
        if rep is None or rep.status != 403:
            signaler("pair B sur /admin/victimes : 403 attendu")
        nav.close()

    for e in erreurs_console:
        if "favicon" in e.lower():
            continue
        signaler("console : " + e)
    print(f"\n{len(problemes)} point(s) à signaler.")
    return 1 if problemes else 0


if __name__ == "__main__":
    sys.exit(main())
