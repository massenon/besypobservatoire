"""
Parcours navigateur de la phase 6 (Chrome réel, Playwright) : messagerie interne, messages d'un cas, accusés de lecture, masquage,
cloche et centre de notifications, préférences, sondage suspendu en onglet masqué, axe-core A/AA et débordement aux 4 largeurs.
BASE LOCALE : seed_local.php puis seed_phase6.php, serveur `php artisan serve --port=8765` ET `php artisan queue:work --sleep=1` (les notifications sont en file), puis ce script, enfin cleanup_local.php.
Sortie 0 = rien à signaler.
"""
import sys
import time
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parent))
from playwright.sync_api import sync_playwright  # noqa: E402

from parcours_phase4 import BASE, confirmer_swal, connexion, controles, problemes, signaler  # noqa: E402


def main() -> int:
    erreurs: list[str] = []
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

        print("== Administrateur : nouvelle conversation vers un pair")
        connexion(admin, "admin.e2e@besypo.invalid", True)
        admin.goto(f"{BASE}/messages")
        admin.wait_for_selector("h1:has-text('Messagerie')")
        controles(admin, "messagerie liste vide")
        admin.click("button:has-text('Nouvelle conversation')")
        admin.wait_for_selector("dialog[open] #f-conv-dest")
        controles(admin, "messagerie dialogue")
        admin.select_option("#f-conv-dest", label="Paire Parcours (Pair éducateur)")
        admin.fill("#f-conv-sujet", "Point sur la semaine")
        admin.fill("#f-conv-msg", "Bonjour, pouvez-vous me tenir au courant du dossier du jour ?")
        admin.click("dialog[open] button:has-text('Envoyer')")
        admin.wait_for_url("**/messages/*")
        admin.wait_for_selector(".chat-msg-moi:has-text('Bonjour, pouvez-vous')")
        controles(admin, "messagerie fil admin")

        print("== Pair : non lu, ouverture, réponse, coordonnées refusées")
        connexion(pair, "pair.a.e2e@besypo.invalid")
        pair.goto(f"{BASE}/messages")
        pair.wait_for_selector("text=Point sur la semaine")
        if pair.locator("[data-testid=kpi-non-lus]").inner_text().strip() != "1":
            signaler("KPI non lus du pair attendu = 1")
        if pair.locator("nav[aria-label='Navigation principale'] .nav-count").first.inner_text().strip() != "1":
            signaler("pastille de la barre latérale attendue = 1")
        controles(pair, "messagerie liste pair")
        pair.click("a.chat-item:has-text('Point sur la semaine')")
        pair.wait_for_selector(".chat-msg-autre")
        pair.fill("#chat-texte", "Appelez-moi au 97 12 34 56")
        pair.keyboard.press("Enter")
        pair.wait_for_selector("#chat-erreur")
        if "coordonnée" not in pair.inner_text("#chat-erreur") and "e-mail" not in pair.inner_text("#chat-erreur"):
            signaler("refus des coordonnées absent")
        if pair.locator("text=Réessayer").count() != 1:
            signaler("bouton Réessayer absent")
        pair.fill("#chat-texte", "Bien reçu, je fais le point cet après-midi.")
        pair.keyboard.press("Shift+Enter")
        pair.keyboard.type("Deuxième ligne")
        pair.keyboard.press("Enter")
        pair.wait_for_selector(".chat-msg-moi:has-text('Deuxième ligne')")
        controles(pair, "messagerie fil pair")

        print("== Administrateur : reçoit la réponse par sondage, accusé de lecture, cloche")
        admin.wait_for_selector(".chat-msg-autre:has-text('Deuxième ligne')", timeout=20000)
        pair.wait_for_selector(".chat-lu:has-text('Lu')", timeout=20000)

        print("== Messages d'un cas (onglet Messages)")
        pair.goto(f"{BASE}/pair/cas")
        pair.click("a:has-text('CAS-')")
        pair.wait_for_selector("h1:has-text('Cas CAS-')")
        url_cas = pair.url.split("?")[0].replace("/pair/cas/", "/admin/cas/")
        admin.goto(url_cas + "?onglet=messages")
        admin.wait_for_selector("text=Aucun message. Écrivez le premier.")
        controles(admin, "cas onglet messages vide")
        admin.fill("#chat-texte", "Bonjour, merci de me tenir informé de ce cas.")
        admin.keyboard.press("Enter")
        admin.wait_for_selector(".chat-msg-moi:has-text('merci de me tenir')")
        admin.goto(f"{BASE}/tableau-de-bord")
        pair.click("button[role=tab]:has-text('Messages')")
        pair.wait_for_selector(".chat-msg-autre:has-text('merci de me tenir')")
        pair.fill("#chat-texte", "Message interne sur ce cas, sans nom de personne.")
        pair.keyboard.press("Enter")
        pair.wait_for_selector(".chat-msg-moi:has-text('Message interne sur ce cas')")
        controles(pair, "cas onglet messages")

        print("== Administrateur : cloche, centre, ouverture, masquage")
        admin.goto(f"{BASE}/tableau-de-bord")
        admin.wait_for_selector("[data-testid=cloche]")
        libelle = admin.get_attribute("[data-testid=cloche]", "aria-label")
        if "non lue" not in libelle or libelle.startswith("Notifications, 0"):
            signaler(f"cloche sans notification : {libelle}")
        admin.click("[data-testid=cloche]")
        admin.wait_for_selector("#cloche-panneau .cloche-item")
        controles(admin, "cloche ouverte", axe=True)
        admin.keyboard.press("Escape")
        admin.goto(f"{BASE}/notifications")
        admin.wait_for_selector("h1:has-text('Notifications')")
        controles(admin, "notifications centre")
        admin.locator(".ntf-titre", has_text="Nouveau message sur le cas").first.click()
        admin.wait_for_selector(".chat-msg-autre:has-text('Message interne sur ce cas')")
        admin.locator(".chat-msg-autre:has-text('Message interne sur ce cas') button:has-text('Masquer')").click()
        confirmer_swal(admin, {"motif": "Test de masquage"})
        admin.wait_for_selector(".chat-masque:has-text('Test de masquage')")
        controles(admin, "cas messages masque admin")
        pair.reload()
        pair.click("button[role=tab]:has-text('Messages')")
        pair.wait_for_selector("text=Message masqué par un administrateur")
        if pair.locator("text=Message interne sur ce cas").count():
            signaler("le contenu masqué est visible du pair")

        print("== Centre de notifications du pair : marquer, préférences")
        pair.goto(f"{BASE}/notifications")
        pair.wait_for_selector("h1:has-text('Notifications')")
        if pair.locator("button:has-text('Tout marquer comme lu')").count():
            pair.click("button:has-text('Tout marquer comme lu')")
            pair.wait_for_selector("text=Toutes les notifications sont marquées")
        else:
            print("  (aucune notification non lue : déjà lues à l'ouverture des conversations)")
        pair.goto(f"{BASE}/notifications/preferences")
        pair.wait_for_selector("h1:has-text('Préférences de notification')")
        controles(pair, "notifications preferences")
        pair.locator("input[id='pref-chat__message-mail']").check()
        pair.click("button:has-text('Enregistrer')")
        pair.wait_for_selector("text=Préférences enregistrées")

        print("== Sondage suspendu en onglet masqué")
        pair.goto(f"{BASE}/messages")
        pair.click("a.chat-item >> nth=0")
        pair.wait_for_selector("#chat-texte")
        requetes: list[float] = []
        pair.on("request", lambda r: requetes.append(time.time()) if "livewire" in r.url and "update" in r.url else None)
        pair.evaluate("""() => { Object.defineProperty(document, 'hidden', {configurable: true, get: () => true});
            Object.defineProperty(document, 'visibilityState', {configurable: true, get: () => 'hidden'});
            document.dispatchEvent(new Event('visibilitychange')); }""")
        pair.wait_for_timeout(1500)
        requetes.clear()
        pair.wait_for_timeout(14000)
        if requetes:
            signaler(f"{len(requetes)} requête(s) Livewire pendant que l'onglet est masqué")
        pair.evaluate("""() => { Object.defineProperty(document, 'hidden', {configurable: true, get: () => false});
            Object.defineProperty(document, 'visibilityState', {configurable: true, get: () => 'visible'});
            document.dispatchEvent(new Event('visibilitychange')); }""")
        pair.wait_for_timeout(2500)
        if not requetes:
            signaler("le sondage ne reprend pas quand l'onglet redevient visible")

        print("== Archives (admin)")
        admin.goto(f"{BASE}/admin/messages/archives")
        admin.wait_for_selector("h1:has-text('Archives de messagerie')")
        controles(admin, "messagerie archives")

        ca.close()
        cp.close()
        nav.close()

    erreurs = [e for e in erreurs if "favicon" not in e]
    for e in erreurs:
        signaler("console : " + e)
    print("PROBLÈMES :", len(problemes))
    return 1 if problemes else 0


if __name__ == "__main__":
    sys.exit(main())
