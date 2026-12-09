/*
 * Confirmations SweetAlert2 (docs/instructions/MODAL_DELETE_POPUP_WARNING.md, niveaux N1 à N3).
 * Un bouton porte `data-swal` (JSON) : au clic, une fenêtre de confirmation s'ouvre ; après validation,
 *  - soit une méthode du composant Livewire parent est appelée : `appel` + `args` + un objet des valeurs saisies ;
 *  - soit (sans `appel`) le formulaire parent est soumis.
 * Règles : focus initial sur « Annuler » (R-D1), Annuler à gauche et action à droite (R-D3), Échap et clic extérieur annulent (R-D4),
 * l'action serveur revérifie tout (R-D5). Les textes sont posés avec textContent : aucune injection HTML.
 * Configuration : { titre, texte, niveau 1|2|3, confirmer, danger, champs[], suite[] (fenêtres suivantes), appel, args }.
 * Champ : { nom, type: texte|zone|select|motdepasse|case, label, requis, attendu, options[{valeur, libelle}], aide, max }.
 */
let Swal = null;

async function charger() {
    if (!Swal) {
        Swal = (await import('sweetalert2/dist/sweetalert2.esm.js')).default;
    }
    return Swal;
}

let compteur = 0;

function construireChamps(champs) {
    const conteneur = document.createElement('div');
    conteneur.className = 'bp-swal-champs';
    for (const champ of champs) {
        const id = `bp-sw-${++compteur}`;
        const bloc = document.createElement('div');
        bloc.className = 'bp-swal-champ';
        const etiquette = document.createElement('label');
        etiquette.htmlFor = id;
        etiquette.textContent = champ.label + (champ.requis ? ' (obligatoire)' : ' (facultatif)');
        let controle;
        if (champ.type === 'zone') {
            controle = document.createElement('textarea');
            controle.rows = 3;
        } else if (champ.type === 'select') {
            controle = document.createElement('select');
            const vide = document.createElement('option');
            vide.value = '';
            vide.textContent = 'Choisir…';
            controle.append(vide);
            for (const o of champ.options ?? []) {
                const option = document.createElement('option');
                option.value = o.valeur;
                option.textContent = o.libelle;
                controle.append(option);
            }
        } else if (champ.type === 'case') {
            controle = document.createElement('input');
            controle.type = 'checkbox';
            bloc.classList.add('bp-swal-case');
            bloc.append(controle, etiquette);
        } else {
            controle = document.createElement('input');
            controle.type = champ.type === 'motdepasse' ? 'password' : 'text';
            controle.autocomplete = champ.type === 'motdepasse' ? 'current-password' : 'off';
        }
        controle.id = id;
        controle.dataset.nom = champ.nom;
        if (champ.max) {
            controle.maxLength = champ.max;
        }
        if (champ.requis) {
            controle.setAttribute('aria-required', 'true');
        }
        if (champ.type !== 'case') {
            bloc.append(etiquette, controle);
        }
        if (champ.aide) {
            const aide = document.createElement('p');
            aide.className = 'bp-swal-aide';
            aide.id = `${id}-aide`;
            aide.textContent = champ.aide;
            controle.setAttribute('aria-describedby', aide.id);
            bloc.append(aide);
        }
        conteneur.append(bloc);
    }
    return conteneur;
}

function lire(conteneur, champs) {
    const valeurs = {};
    for (const champ of champs) {
        const el = conteneur.querySelector(`[data-nom="${champ.nom}"]`);
        const valeur = champ.type === 'case' ? el.checked : el.value.trim();
        if (champ.requis && (valeur === '' || valeur === false)) {
            return { erreur: champ.type === 'case' ? 'Cochez la case pour continuer.' : `Le champ « ${champ.label} » est obligatoire.` };
        }
        if (champ.attendu && String(valeur).toUpperCase() !== String(champ.attendu).toUpperCase()) {
            return { erreur: 'Le texte saisi ne correspond pas.' };
        }
        valeurs[champ.nom] = valeur;
    }
    return { valeurs };
}

/** Affiche une ou plusieurs fenêtres successives ; renvoie les valeurs fusionnées, ou null si annulé. */
export async function confirmer(config) {
    const S = await charger();
    const etapes = [config, ...(config.suite ?? [])];
    let toutes = {};
    for (const etape of etapes) {
        const champs = etape.champs ?? [];
        const conteneur = champs.length ? construireChamps(champs) : null;
        const resultat = await S.fire({
            icon: etape.danger ? 'warning' : 'question',
            title: etape.titre,
            text: etape.texte,
            html: conteneur ?? undefined,
            showCancelButton: true,
            focusCancel: true,
            reverseButtons: true,
            confirmButtonText: etape.confirmer ?? 'Confirmer',
            cancelButtonText: 'Annuler',
            buttonsStyling: false,
            allowOutsideClick: true,
            allowEscapeKey: true,
            scrollbarPadding: false,
            customClass: {
                popup: 'bp-swal',
                confirmButton: etape.danger ? 'bp-btn bp-btn-danger' : 'bp-btn bp-btn-primary',
                cancelButton: 'bp-btn bp-btn-secondary',
                actions: 'bp-swal-actions',
            },
            didOpen: (popup) => {
                popup.setAttribute('role', 'alertdialog');
                popup.setAttribute('aria-modal', 'true');
            },
            preConfirm: () => {
                if (!conteneur) {
                    return true;
                }
                const lu = lire(conteneur, champs);
                if (lu.erreur) {
                    S.showValidationMessage(lu.erreur);
                    return false;
                }
                return lu.valeurs;
            },
        });
        if (!resultat.isConfirmed) {
            return null;
        }
        if (resultat.value && typeof resultat.value === 'object') {
            toutes = { ...toutes, ...resultat.value };
        }
    }
    return toutes;
}

document.addEventListener('click', async (e) => {
    const bouton = e.target instanceof Element ? e.target.closest('[data-swal]') : null;
    if (!bouton || bouton.disabled) {
        return;
    }
    e.preventDefault();
    e.stopImmediatePropagation();
    let config;
    try {
        config = JSON.parse(bouton.dataset.swal ?? '');
    } catch {
        return;
    }
    const valeurs = await confirmer(config);
    if (valeurs === null) {
        bouton.focus();
        return;
    }
    if (config.appel) {
        const racine = bouton.closest('[wire\\:id]');
        const composant = racine ? window.Livewire?.find(racine.getAttribute('wire:id')) : null;
        if (composant) {
            await composant.call(config.appel, ...(config.args ?? []), valeurs);
        }
        return;
    }
    const formulaire = bouton.closest('form');
    if (formulaire) {
        formulaire.requestSubmit();
    }
}, true);
