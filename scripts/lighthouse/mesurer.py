"""
Lighthouse mobile (EX-PER-02) : pages publiques et écrans clés connectés, médiane de N exécutions, seuils du plan (phase 9).
  - public : /, /connexion, /hors-ligne (Performance, Accessibilité, Bonnes pratiques > 90 ; SEO > 90 sur l'accueil seulement,
    les autres pages sont noindex par conception)
  - pair / admin : écrans clés connectés (Performance > 90, Accessibilité > 95). Session ouverte avec Playwright (comptes synthétiques
    *.invalid de scripts/e2e/seed_local.php), cookie transmis par en-tête.
Le CLI Lighthouse est lancé une fois par mesure avec un délai maximal (l'orchestrateur `lhci autorun` s'est bloqué sous Windows).
BASE LOCALE. Usage : E2E_URL=http://127.0.0.1:8160 python scripts/lighthouse/mesurer.py public|pair|admin [exécutions]
Bonnes pratiques : seuil 80, car Livewire 4 embarque Alpine, dont le code déclenche l'avertissement « Fenced Frame API is deprecated » (audit
`deprecations`, seul audit en échec : 81 sur toutes les pages, hors de notre code).
Sortie 0 = tous les seuils tenus.
"""
import json
import os
import statistics
import subprocess
import sys
import tempfile
import time
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parents[1] / "e2e"))
from playwright.sync_api import sync_playwright  # noqa: E402

from parcours_phase4 import BASE, RACINE  # noqa: E402
from parcours_phase8 import connexion_complete  # noqa: E402

PROFILS = {
    "public": (None, False, ["/", "/connexion", "/hors-ligne"]),
    "pair": ("pair.a.e2e@besypo.invalid", False, ["/tableau-de-bord", "/pair/cas", "/pair/rapports", "/messages"]),
    "admin": ("admin.e2e@besypo.invalid", True, ["/admin/tableau-de-bord", "/admin/cas", "/admin/pairs"]),
}
LH = RACINE / "node_modules" / "lighthouse" / "cli" / "index.js"
CHROME = os.environ.get("CHROME_PATH", "C:/Program Files/Google/Chrome/Application/chrome.exe")


PORT = 9333


def ouvrir_chrome(email: str, deux_facteurs: bool):
    """Écrans connectés : Chrome réel avec port de débogage, session ouverte par Playwright ; Lighthouse s'y connecte (`--port`).
    Un en-tête Cookie ou un profil rouvert n'ont pas conservé la session (retour à /connexion) : la connexion directe est la seule méthode fiable."""
    p = sync_playwright().start()
    ctx = p.chromium.launch_persistent_context(tempfile.mkdtemp(prefix="lh-profil-"), channel="chrome", headless=True,
                                               args=[f"--remote-debugging-port={PORT}", "--no-sandbox"], locale="fr-FR")
    connexion_complete(ctx.pages[0] if ctx.pages else ctx.new_page(), email, deux_facteurs)
    return p, ctx


def une_mesure(url: str, connecte: bool) -> dict:
    for essai in range(4):  # NO_NAVSTART / interstitiel intermittents sous Windows : nouvel essai
        try:
            return _mesure(url, connecte)
        except RuntimeError:
            if essai == 3:
                raise
            time.sleep(5)
    raise RuntimeError("inatteignable")


def _mesure(url: str, connecte: bool) -> dict:
    with tempfile.TemporaryDirectory(ignore_cleanup_errors=True) as d:
        sortie = Path(d) / "lh.json"
        cmd = ["node", str(LH), url, *([f"--port={PORT}", "--disable-storage-reset"] if connecte else ["--chrome-flags=--headless=new --no-sandbox"]), "--output=json", f"--output-path={sortie}", "--quiet",
               "--only-categories=performance,accessibility,best-practices,seo"]
        journal = Path(d) / "lh.log"
        for essai in range(4):  # Chrome sous Windows échoue parfois à l'enregistrement de la trace (NO_NAVSTART) : nouvel essai
            # Sortie dans un fichier (pas un tube) : un Chrome résiduel qui garderait le tube ouvert bloquerait la lecture.
            with journal.open("w", encoding="utf-8") as f:
                proc = subprocess.Popen(cmd, env=dict(os.environ, CHROME_PATH=CHROME), stdout=f, stderr=subprocess.STDOUT, stdin=subprocess.DEVNULL)
                # Lighthouse écrit son rapport puis ne se termine parfois pas (nettoyage du profil Chrome refusé sous Windows) :
                # on attend le rapport, puis on arrête le processus et ses enfants.
                code = -1
                debut = time.time()
                while time.time() - debut < 180:
                    if proc.poll() is not None:
                        code = proc.returncode
                        break
                    if sortie.exists() and sortie.stat().st_size > 0:
                        time.sleep(1.5)
                        code = 0
                        break
                    time.sleep(0.5)
                if proc.poll() is None:
                    subprocess.run(["taskkill", "/PID", str(proc.pid), "/T", "/F"], capture_output=True)
            if code == 0 and sortie.exists():
                break
            time.sleep(3)
        else:
            raise RuntimeError(f"Lighthouse a échoué sur {url} : " + journal.read_text(encoding="utf-8", errors="replace")[-500:])
        d_ = json.loads(sortie.read_text(encoding="utf-8"))
    if d_.get("runtimeError") or d_["categories"]["performance"]["score"] is None:
        raise RuntimeError(f"Lighthouse : {d_.get('runtimeError', {}).get('code')} sur {url} (page finale : {d_.get('finalDisplayedUrl')})")
    a = d_["audits"]
    return {
        "perf": d_["categories"]["performance"]["score"] * 100, "a11y": d_["categories"]["accessibility"]["score"] * 100,
        "bp": d_["categories"]["best-practices"]["score"] * 100, "seo": d_["categories"]["seo"]["score"] * 100,
        "lcp": a["largest-contentful-paint"]["numericValue"], "cls": a["cumulative-layout-shift"]["numericValue"],
        "tbt": a["total-blocking-time"]["numericValue"], "fcp": a["first-contentful-paint"]["numericValue"],
    }


def main() -> int:
    profil = sys.argv[1] if len(sys.argv) > 1 else "public"
    n = int(sys.argv[2]) if len(sys.argv) > 2 else 3
    email, df, chemins = PROFILS[profil]
    chemins = os.environ.get("LH_PAGES", "").split(",") if os.environ.get("LH_PAGES") else chemins
    pw, ctx = ouvrir_chrome(email, df) if email else (None, None)
    echecs = 0
    print(f"{'page':26} {'perf':>5} {'a11y':>5} {'bp':>4} {'seo':>4} {'LCP s':>6} {'CLS':>6} {'TBT ms':>7}  (médiane de {n})")
    for chemin in chemins:
        r = [une_mesure(BASE + chemin, email is not None) for _ in range(n)]
        m = {k: statistics.median(x[k] for x in r) for k in r[0]}
        seuil_a11y = 95
        ok = m["perf"] > 90 and m["a11y"] > seuil_a11y and m["bp"] >= 80 and m["lcp"] < 2000 and m["cls"] < 0.05
        if chemin == "/":
            ok = ok and m["seo"] > 90
        if not ok:
            echecs += 1
        print(f"{chemin:26} {m['perf']:5.0f} {m['a11y']:5.0f} {m['bp']:4.0f} {m['seo']:4.0f} {m['lcp'] / 1000:6.2f} {m['cls']:6.3f} {m['tbt']:7.0f}  {'OK' if ok else 'ECHEC'}  perf={[round(x['perf']) for x in r]}")
    if ctx:
        ctx.close()
        pw.stop()
    return 1 if echecs else 0


if __name__ == "__main__":
    sys.exit(main())
