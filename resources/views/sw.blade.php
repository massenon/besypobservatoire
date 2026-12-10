/*
 * BESYPO Observatoire : service worker unique (EX-PWA-02, 04). Version {{ $version }}.
 * Règles : (1) seuls les fichiers versionnés (/build/assets) et les images publiques sont mis en cache ;
 * (2) aucune page n'est jamais mise en cache : les navigations passent par le réseau, avec la page « hors connexion » en repli ;
 * (3) aucune réponse HTML n'est stockée ; (4) les caches sont vidés à la déconnexion (message « purge »).
 */
const VERSION = @json($version);
const CACHE = 'besypo-assets-' + VERSION;
const HORS_LIGNE = '/hors-ligne';
const PRECACHE = @json($precache, JSON_UNESCAPED_SLASHES);
const STATIQUE = /^\/(build\/assets|images\/ganho)\//;

async function precharger() {
    const cache = await caches.open(CACHE);
    await Promise.all(PRECACHE.map(async (url) => {
        const reponse = await fetch(new Request(url, { cache: 'reload', credentials: 'omit' }));
        if (!reponse.ok && url === HORS_LIGNE) {
            throw new Error('page hors connexion indisponible');
        }
        if (reponse.ok) {
            await cache.put(url, reponse);
        }
    }));
}

async function purger() {
    const noms = await caches.keys();
    await Promise.all(noms.filter((n) => n.startsWith('besypo-')).map((n) => caches.delete(n)));
    await precharger();
}

async function dAbordCache(requete) {
    const cache = await caches.open(CACHE);
    const connue = await cache.match(requete);
    if (connue) {
        return connue;
    }
    const reponse = await fetch(requete);
    const type = reponse.headers.get('Content-Type') || '';
    if (reponse.ok && reponse.type === 'basic' && !reponse.redirected && !type.startsWith('text/html')) {
        await cache.put(requete, reponse.clone());
    }
    return reponse;
}

self.addEventListener('install', (evenement) => {
    evenement.waitUntil(precharger().then(() => self.skipWaiting()));
});

self.addEventListener('activate', (evenement) => {
    evenement.waitUntil((async () => {
        const noms = await caches.keys();
        await Promise.all(noms.filter((n) => n.startsWith('besypo-') && n !== CACHE).map((n) => caches.delete(n)));
        await self.clients.claim();
    })());
});

self.addEventListener('fetch', (evenement) => {
    const requete = evenement.request;
    if (requete.method !== 'GET') {
        return;
    }
    const url = new URL(requete.url);
    if (url.origin !== self.location.origin) {
        return;
    }
    if (requete.mode === 'navigate') {
        evenement.respondWith(fetch(requete).catch(async () => (await (await caches.open(CACHE)).match(HORS_LIGNE)) || Response.error()));
        return;
    }
    if (STATIQUE.test(url.pathname) && !requete.headers.has('range')) {
        evenement.respondWith(dAbordCache(requete));
    }
});

self.addEventListener('message', (evenement) => {
    if (evenement.data && evenement.data.type === 'purge') {
        evenement.waitUntil(purger());
    }
});
