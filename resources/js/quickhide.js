/*
 * Masquage rapide (pairs sur le terrain) : bouton « Masquer » ou raccourci Alt+Maj+M.
 * Comportement exact : (1) l'écran est remplacé sur-le-champ, sans requête réseau, par une page neutre vide
 * titrée « Document » ; (2) la session est verrouillée côté serveur (POST /session/masquer) ;
 * (3) la page est remplacée (sans entrée d'historique) par l'écran de verrouillage neutre qui demande le mot de passe.
 * Ce n'est PAS un bouton « quitter » : aucune déconnexion, aucune redirection vers un site externe.
 */
let enCours = false;

function masquer() {
    if (enCours) {
        return;
    }
    const neutre = document.getElementById('bp-neutral');
    const racine = document.querySelector('[data-quick-hide-root]');
    if (!neutre) {
        return;
    }
    enCours = true;
    // Une fenêtre modale reste visible au premier plan : on les ferme avant de masquer.
    document.querySelectorAll('dialog[open]').forEach((d) => d.close());
    document.title = 'Document';
    neutre.hidden = false;
    if (racine) {
        racine.hidden = true;
    }
    const jeton = document.querySelector('meta[name="csrf-token"]')?.content ?? '';
    const donnees = new FormData();
    donnees.append('_token', jeton);
    fetch(neutre.dataset.lockUrl, { method: 'POST', body: donnees, keepalive: true, credentials: 'same-origin' })
        .catch(() => {})
        .finally(() => window.location.replace(neutre.dataset.lockedUrl));
}

document.addEventListener('click', (e) => {
    if (e.target instanceof Element && e.target.closest('[data-quick-hide]')) {
        e.preventDefault();
        masquer();
    }
});

document.addEventListener('keydown', (e) => {
    if (e.altKey && e.shiftKey && e.code === 'KeyM') {
        e.preventDefault();
        masquer();
    }
});
