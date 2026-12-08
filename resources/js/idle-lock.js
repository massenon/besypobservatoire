/*
 * Verrouillage sur inactivité. La décision réelle est prise côté serveur (middleware SessionPolicy) ;
 * ce script ne fait qu'anticiper l'échéance : il verrouille l'écran à l'heure et maintient la session vive
 * (ping limité à une fois par minute) tant que l'utilisateur est actif. Onglets synchronisés par BroadcastChannel.
 */
(function () {
    const corps = () => document.body;
    let delai = 0;
    let derniere = Date.now();
    let dernierPing = 0;
    let avertit = false;
    let minuteur = null;
    let canal = null;

    const jeton = () => document.querySelector('meta[name="csrf-token"]')?.content ?? '';

    function post(url) {
        const donnees = new FormData();
        donnees.append('_token', jeton());
        return fetch(url, { method: 'POST', body: donnees, keepalive: true, credentials: 'same-origin' });
    }

    function verrouiller() {
        const b = corps();
        post(b.dataset.lockUrl).catch(() => {}).finally(() => window.location.replace(b.dataset.lockedUrl));
    }

    function activite() {
        const maintenant = Date.now();
        derniere = maintenant;
        avertit = false;
        if (maintenant - dernierPing > 60000) {
            dernierPing = maintenant;
            post(corps().dataset.pingUrl).catch(() => {});
            canal?.postMessage({ type: 'activite', t: maintenant });
        }
    }

    function verifier() {
        const ecoule = Date.now() - derniere;
        if (ecoule >= delai) {
            verrouiller();
        } else if (!avertit && delai - ecoule <= 60000 && delai > 120000) {
            avertit = true;
            window.bpToast?.({ type: 'warning', message: 'Votre session va se verrouiller dans 1 minute.' });
        }
    }

    function demarrer() {
        const b = corps();
        const secondes = Number(b.dataset.lockAfter || 0);
        if (b.dataset.zone !== 'privee' || !secondes || b.dataset.locked === '1') {
            return;
        }
        delai = secondes * 1000;
        derniere = Date.now();
        if (minuteur) {
            return;
        }
        ['pointerdown', 'keydown', 'touchstart', 'scroll'].forEach((n) =>
            window.addEventListener(n, activite, { passive: true }));
        if ('BroadcastChannel' in window) {
            canal = new BroadcastChannel('bp-session');
            canal.onmessage = (m) => {
                if (m.data?.type === 'activite') {
                    derniere = m.data.t;
                    avertit = false;
                } else if (m.data?.type === 'verrou') {
                    window.location.replace(corps().dataset.lockedUrl);
                }
            };
        }
        minuteur = setInterval(verifier, 5000);
    }

    document.addEventListener('DOMContentLoaded', demarrer);
    document.addEventListener('livewire:navigated', demarrer);
})();
