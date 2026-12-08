/*
 * Consentement à la mesure d'audience (zones PUBLIQUES uniquement).
 * Matomo auto-hébergé : le traceur n'est chargé qu'après un « Accepter » explicite ; sans configuration
 * (URL et identifiant du site absents de la page), rien n'est affiché ni chargé.
 */
const CLE = 'bp_consent';

function lire() {
    return document.cookie.split('; ').find((c) => c.startsWith(CLE + '='))?.split('=')[1] ?? null;
}

function ecrire(valeur) {
    document.cookie = `${CLE}=${valeur}; Max-Age=15552000; Path=/; SameSite=Lax; Secure`;
}

function charger(baniere) {
    const url = baniere.dataset.matomoUrl;
    const site = baniere.dataset.matomoSite;
    if (!url || !site) {
        return;
    }
    const _paq = (window._paq = window._paq || []);
    _paq.push(['setConsentGiven'], ['trackPageView'], ['enableLinkTracking']);
    _paq.push(['setTrackerUrl', `${url}/matomo.php`], ['setSiteId', site]);
    const s = document.createElement('script');
    s.async = true;
    s.src = `${url}/matomo.js`;
    document.head.appendChild(s);
}

function init() {
    const baniere = document.getElementById('bp-consent');
    if (!baniere || !baniere.dataset.matomoUrl) {
        return;
    }
    const etat = lire();
    if (etat === 'oui') {
        charger(baniere);
    } else if (etat === null) {
        baniere.hidden = false;
    }
    baniere.addEventListener('click', (e) => {
        const bouton = e.target.closest('[data-consent]');
        if (!bouton) {
            return;
        }
        const choix = bouton.dataset.consent;
        ecrire(choix);
        baniere.hidden = true;
        if (choix === 'oui') {
            charger(baniere);
        }
    });
}

document.addEventListener('DOMContentLoaded', init);
