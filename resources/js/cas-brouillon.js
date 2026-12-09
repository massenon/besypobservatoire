/*
 * Brouillon local de la déclaration d'un cas (FRS SCR-CAS-02) : seules les LISTES choisies (catégorie, type de violence,
 * services) sont gardées dans le navigateur. Jamais le récit, le lieu, ni aucune donnée de la personne.
 * Effacé dès que le cas est créé. Sans stockage disponible, la page fonctionne normalement.
 */
const CLE = 'bp_cas_brouillon';

function lire() {
    try {
        return JSON.parse(window.localStorage.getItem(CLE) || 'null');
    } catch {
        return null;
    }
}

function ecrire(donnees) {
    try {
        window.localStorage.setItem(CLE, JSON.stringify(donnees));
    } catch {
        /* stockage indisponible : ignoré */
    }
}

function effacer() {
    try {
        window.localStorage.removeItem(CLE);
    } catch {
        /* ignoré */
    }
}

function composant(formulaire) {
    const racine = formulaire.closest('[wire\:id]');

    return racine && window.Livewire ? window.Livewire.find(racine.getAttribute('wire:id')) : null;
}

document.addEventListener('change', (e) => {
    const champ = e.target instanceof Element ? e.target.closest('[data-brouillon-champ]') : null;
    if (!champ) {
        return;
    }
    const formulaire = champ.closest('#cas-form');
    if (!formulaire) {
        return;
    }
    const brouillon = lire() || {};
    const nom = champ.dataset.brouillonChamp;
    if (nom === 'services') {
        brouillon.services = [...formulaire.querySelectorAll('[data-brouillon-champ="services"]:checked')].map((c) => c.value);
    } else {
        brouillon[nom] = champ.value;
    }
    ecrire(brouillon);
});

function proposer() {
    const banniere = document.querySelector('[data-brouillon-banniere]');
    const brouillon = lire();
    if (!banniere || !brouillon || (!brouillon.categorieId && !brouillon.typeViolenceId && !(brouillon.services || []).length)) {
        return;
    }
    banniere.hidden = false;
}

document.addEventListener('click', (e) => {
    const cible = e.target instanceof Element ? e.target : null;
    const reprendre = cible?.closest('[data-brouillon-reprendre]');
    const ignorer = cible?.closest('[data-brouillon-ignorer]');
    if (!reprendre && !ignorer) {
        return;
    }
    const formulaire = (reprendre || ignorer).closest('#cas-form');
    const brouillon = lire();
    if (reprendre && formulaire && brouillon) {
        const lw = composant(formulaire);
        if (lw) {
            if (brouillon.categorieId) lw.$set('form.categorieId', brouillon.categorieId);
            if (brouillon.typeViolenceId) lw.$set('form.typeViolenceId', brouillon.typeViolenceId);
            if (brouillon.services?.length) lw.$set('form.services', brouillon.services);
        }
    } else {
        effacer();
    }
    (reprendre || ignorer).closest('[data-brouillon-banniere]').hidden = true;
});

document.addEventListener('livewire:init', () => window.Livewire.on('cas-declare', effacer));
document.addEventListener('livewire:navigated', proposer);
document.addEventListener('DOMContentLoaded', proposer);
