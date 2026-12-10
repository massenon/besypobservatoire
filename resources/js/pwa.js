/*
 * PWA (EX-PWA-01 à 04) : enregistrement du service worker unique, vidage des caches à la déconnexion, invitation d'installation.
 * Le service worker ne met en cache que des fichiers versionnés ou publics (jamais une page) : voir resources/views/sw.blade.php.
 */
const CLE_FERME = 'bp_install_ferme';
const REPORT_MS = 14 * 24 * 3600 * 1000;
const DELAI_MS = 20000;

// L'événement peut survenir avant le démarrage d'Alpine : on le garde au niveau du module.
let evenementInstallation = null;
window.addEventListener('beforeinstallprompt', (e) => {
    e.preventDefault();
    evenementInstallation = e;
    document.dispatchEvent(new CustomEvent('bp:installable'));
});

function purgerCaches() {
    const sw = navigator.serviceWorker;
    if (sw?.controller) {
        sw.controller.postMessage({ type: 'purge' });
    } else if ('caches' in window) {
        caches.keys().then((cles) => cles.filter((c) => c.startsWith('besypo-')).forEach((c) => caches.delete(c)));
    }
}

if ('serviceWorker' in navigator && window.isSecureContext) {
    window.addEventListener('load', () => {
        navigator.serviceWorker.register('/sw.js', { scope: '/', updateViaCache: 'none' }).catch(() => {});
    });
}

// Déconnexion : les caches du navigateur sont vidés (EX-PWA-04), puis reconstitués avec la seule coquille publique.
document.addEventListener('submit', (e) => {
    if (e.target instanceof HTMLFormElement && e.target.dataset.logout !== undefined) {
        purgerCaches();
    }
});

function lireFerme() {
    try {
        return Number(localStorage.getItem(CLE_FERME) || 0);
    } catch {
        return 0;
    }
}

function memoriserFerme() {
    try {
        localStorage.setItem(CLE_FERME, String(Date.now()));
    } catch {
        // Stockage indisponible : l'invitation pourra se réafficher, sans conséquence.
    }
}

function dejaInstallee() {
    return window.matchMedia('(display-mode: standalone)').matches || navigator.standalone === true;
}

function moment() {
    const actif = document.activeElement;
    const saisie = actif && ['INPUT', 'TEXTAREA', 'SELECT'].includes(actif.tagName);
    const consentement = document.querySelector('#bp-consent:not([hidden])');

    return !document.hidden && !saisie && !consentement && !document.querySelector('dialog[open]') && document.body.dataset.locked !== '1';
}

document.addEventListener('alpine:init', () => {
    window.Alpine.data('installPrompt', () => ({
        visible: false,
        canPrompt: false,
        ios: false,
        essais: 0,
        init() {
            if (dejaInstallee() || Date.now() - lireFerme() < REPORT_MS) {
                return;
            }
            this.ios = /iphone|ipad|ipod/i.test(navigator.userAgent) && !/crios|fxios/i.test(navigator.userAgent);
            const pret = () => {
                this.canPrompt = evenementInstallation !== null;
                this.planifier();
            };
            document.addEventListener('bp:installable', pret, { once: true });
            window.addEventListener('appinstalled', () => this.fermer());
            if (evenementInstallation || this.ios) {
                pret();
            }
        },
        planifier() {
            window.setTimeout(() => this.tenter(), this.essais === 0 ? DELAI_MS : 10000);
        },
        tenter() {
            if (moment()) {
                this.visible = true;
            } else if (++this.essais < 12) {
                this.planifier();
            }
        },
        async installer() {
            if (!evenementInstallation) {
                return;
            }
            evenementInstallation.prompt();
            const choix = await evenementInstallation.userChoice;
            evenementInstallation = null;
            this.visible = false;
            if (choix.outcome !== 'accepted') {
                memoriserFerme();
            }
        },
        fermer() {
            this.visible = false;
            memoriserFerme();
        },
    }));
});
