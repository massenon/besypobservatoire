"""
Parcours navigateur de la phase 7 (Chrome réel, Playwright) : rapports (6 onglets), seuil de confidentialité d'un pair, graphique Chart.js
chargé à la demande, export CSV/XLSX avec confirmation du mot de passe (SweetAlert2), téléchargement par URL signée à usage unique,
export de liste, suppression d'une notification avec confirmation SweetAlert2, axe-core A/AA et débordement aux 4 largeurs.
BASE LOCALE : baseline.php > baseline.json, seed_local.php, seed_phase7.php, serveur `php artisan serve --port=8765`, ce script, puis cleanup_local.php.
Sortie 0 = rien à signaler.
"""
import sys
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parent))
from playwright.sync_api import sync_playwright  # noqa: E402

from parcours_phase4 import BASE, MDP, confirmer_swal, connexion, controles, problemes, signaler  # noqa: E402


def main() -> int:
    erreurs: list[str] = []
    telechargements: list[str] = []
    with sync_playwright() as p:
        nav = p.chromium.launch(channel="chrome", headless=True)

        def contexte():
            c = nav.new_context(viewport={"width": 1440, "height": 900}, locale="fr-FR", accept_downloads=True)
            c.set_default_timeout(30000)
            pg = c.new_page()
            pg.on("console", lambda m: erreurs.append(f"{pg.url} : {m.text}") if m.type in ("error", "warning") else None)
            pg.on("pageerror", lambda e: erreurs.append(f"{pg.url} : {e}"))
            return c, pg

        ca, admin = contexte()
        cp, pair = contexte()

        print("== Administrateur : rapports")
        connexion(admin, "admin.e2e@besypo.invalid", True)
        charge_chart = []
        admin.on("request", lambda r: charge_chart.append(r.url) if "/build/assets/auto-" in r.url else None)
        admin.goto(f"{BASE}/admin/rapports?annee=2026")
        admin.wait_for_selector("h1:has-text('Rapports')")
        controles(admin, "rapports general")
        if charge_chart:
            signaler("Chart.js chargé sur l'onglet Général qui n'a pas de graphique")
        for onglet, titre in [("mois-sexe", "Mois et sexe"), ("pair", "Par pair"), ("violence", "Types de violence"), ("categorie", "Catégories"), ("service", "Types de service")]:
            admin.click(f"button.tab-btn:has-text('{titre}')")
            admin.wait_for_selector(f"h2:has-text('Rapport par')", timeout=15000)
            admin.wait_for_selector("[data-testid=rapport-tableau]")
            controles(admin, f"rapports {onglet}")
        admin.click("button.tab-btn:has-text('Types de violence')")
        admin.wait_for_selector("[data-testid=rapport-tableau]")
        admin.wait_for_selector(".rap-canvas canvas")
        admin.wait_for_timeout(1200)
        if not charge_chart:
            signaler("Chart.js n'a pas été chargé pour le graphique")
        dessine = admin.evaluate("() => { const c = document.querySelector('.rap-canvas canvas'); return !!c && c.width > 0 && c.height > 0; }")
        if not dessine:
            signaler("le canevas du graphique est vide")
        if "< 5" in admin.inner_text("[data-testid=rapport-tableau]"):
            signaler("un administrateur voit des cellules masquées")

        print("== Administrateur : export CSV avec confirmation du mot de passe")
        admin.click("[data-testid=exporter-rapport]")
        confirmer_swal(admin, {"format": "csv", "motDePasse": "mauvais-mot-de-passe"})
        admin.wait_for_selector(".bp-toast--error:has-text('Mot de passe incorrect')")
        with admin.expect_download(timeout=30000) as dl:
            admin.click("[data-testid=exporter-rapport]")
            confirmer_swal(admin, {"format": "csv", "motDePasse": MDP})
        d = dl.value
        chemin = Path(d.path())
        contenu = chemin.read_text(encoding="utf-8-sig")
        telechargements.append(d.suggested_filename)
        if "Type de violence" not in contenu or ";" not in contenu:
            signaler("contenu du CSV inattendu : " + contenu[:80])
        with admin.expect_download(timeout=30000) as dl2:
            admin.click("[data-testid=exporter-rapport]")
            confirmer_swal(admin, {"format": "xlsx", "motDePasse": MDP})
        if not dl2.value.suggested_filename.endswith(".xlsx"):
            signaler("nom du fichier XLSX inattendu")

        print("== Administrateur : export d'une liste de cas")
        admin.goto(f"{BASE}/admin/cas")
        admin.wait_for_selector("h1:has-text('Cas')")
        controles(admin, "cas liste avec export", axe=True)
        with admin.expect_download(timeout=30000) as dl3:
            admin.click("[data-testid=exporter-liste]")
            confirmer_swal(admin, {"format": "csv", "motDePasse": MDP})
        liste = Path(dl3.value.path()).read_text(encoding="utf-8-sig")
        if "Numéro" not in liste or "Récit" in liste or "recit" in liste.lower():
            signaler("export de liste inattendu ou contenant un récit")

        print("== Pair : périmètre, seuil de confidentialité, pas d'export")
        connexion(pair, "pair.a.e2e@besypo.invalid")
        pair.goto(f"{BASE}/pair/rapports?annee=2026&onglet=violence")
        pair.wait_for_selector("[data-testid=rapport-tableau]")
        texte = pair.inner_text("[data-testid=rapport-tableau]")
        if "< 5" not in texte:
            signaler("un pair devrait voir des effectifs masqués (< 5) : " + texte[:200])
        if pair.locator("[data-testid=exporter-rapport]").count():
            signaler("un pair voit le bouton Exporter")
        controles(pair, "rapports pair")
        if pair.goto(f"{BASE}/admin/rapports").status != 403:
            signaler("un pair accède à /admin/rapports")

        print("== Pair : suppression d'une notification (confirmation SweetAlert2)")
        pair.goto(f"{BASE}/notifications")
        pair.wait_for_selector("h1:has-text('Notifications')")
        avant = pair.locator(".ntf-titre", has_text="notification de test").count()
        if avant < 2:
            signaler(f"notifications de test attendues (2), trouvées {avant}")
        bouton = pair.locator("button:has-text('Supprimer')").first
        bouton.click()
        pair.wait_for_selector(".swal2-popup:has-text('Supprimer cette notification')")
        if pair.evaluate("document.activeElement.className").find("swal2-cancel") < 0:
            signaler("le focus initial de la confirmation n'est pas sur Annuler")
        pair.locator(".swal2-cancel").click()
        pair.wait_for_timeout(500)
        if pair.locator(".ntf-titre", has_text="notification de test").count() != avant:
            signaler("la notification a été supprimée malgré Annuler")
        controles(pair, "notifications avant suppression", axe=False)
        pair.locator("button:has-text('Supprimer')").first.click()
        pair.wait_for_selector(".swal2-popup")
        pair.screenshot(path=str(Path(__file__).resolve().parents[2] / "storage" / "e2e" / "notification_confirmation.png"))
        pair.locator(".swal2-confirm").click()
        pair.wait_for_selector(".bp-toast--success:has-text('Notification supprimée')")
        pair.wait_for_timeout(500)
        apres = pair.locator(".ntf-titre", has_text="notification de test").count()
        if apres != avant - 1:
            signaler(f"suppression de notification : {avant} -> {apres}")
        controles(pair, "notifications apres suppression")

        ca.close()
        cp.close()
        nav.close()

    erreurs = [e for e in erreurs if "favicon" not in e and not (e.endswith("403 (Forbidden)") and "/admin/rapports" in e)]  # 403 attendu : le pair tente /admin/rapports
    for e in erreurs:
        signaler("console : " + e)
    print("Fichiers téléchargés :", telechargements)
    print("PROBLÈMES :", len(problemes))
    return 1 if problemes else 0


if __name__ == "__main__":
    sys.exit(main())
