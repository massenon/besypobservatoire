/*
 * Toasts SweetAlert2 (docs/instructions/TOAST_INSTRUCTION.md).
 * SweetAlert2 n'est chargé qu'au premier toast (import dynamique) ; sa feuille de style est dans app.css
 * (la version ESM sans CSS évite l'injection d'une balise <style> bloquée par la CSP).
 */
const durations = { success: 4000, info: 5000, warning: 7000, error: 0 };
const mobile = () => window.matchMedia('(max-width: 639px)').matches;
const MAX = 3;
const file = [];
let actifs = 0;

async function afficher({ type = 'info', message, title = null }) {
    const { default: Swal } = await import('sweetalert2/dist/sweetalert2.esm.js');
    const live = type === 'error' || type === 'warning';
    actifs++;
    Swal.fire({
        toast: true,
        target: document.getElementById('bp-toasts') ?? 'body',
        icon: type,
        title: title ?? message,
        text: title ? message : undefined,
        position: mobile() ? 'bottom' : 'top-end',
        showConfirmButton: false,
        showCloseButton: true,
        closeButtonHtml: '<span aria-hidden="true">&times;</span>',
        timer: durations[type] || undefined,
        timerProgressBar: !!durations[type],
        didOpen: (el) => {
            el.setAttribute('role', live ? 'alert' : 'status');
            el.setAttribute('aria-live', live ? 'assertive' : 'polite');
            el.querySelector('.swal2-close')?.setAttribute('aria-label', 'Fermer la notification');
            el.addEventListener('mouseenter', Swal.stopTimer);
            el.addEventListener('mouseleave', Swal.resumeTimer);
            el.addEventListener('focusin', Swal.stopTimer);
            el.addEventListener('focusout', Swal.resumeTimer);
        },
        customClass: { popup: `bp-toast bp-toast--${type}`, container: 'bp-toast-container' },
        // Un toast ne prend jamais le focus (options focusConfirm/returnFocus/heightAuto inutiles et signalées par SweetAlert2).
        scrollbarPadding: false,
    }).then(() => {
        actifs--;
        suivant();
    });
}

// File séquentielle (un seul toast SweetAlert2 actif à la fois, 3 en attente au maximum : le plus ancien est écarté).
function suivant() {
    if (actifs === 0 && file.length) {
        afficher(file.shift());
    }
}

export function toast(payload) {
    if (!payload || !payload.message) {
        return;
    }
    file.push(payload);
    while (file.length > MAX) {
        file.shift();
    }
    suivant();
}

window.bpToast = toast;
window.addEventListener('toast', (e) => toast(e.detail));

// Toast « flash » posé par le serveur dans data-toast du <body> ; lu une fois par navigation.
function lireFlash() {
    const brut = document.body.dataset.toast;
    if (!brut || brut === 'null') {
        return;
    }
    delete document.body.dataset.toast;
    try {
        toast(JSON.parse(brut));
    } catch {
        // Données invalides : ignorées.
    }
}
document.addEventListener('DOMContentLoaded', lireFlash);
document.addEventListener('livewire:navigated', lireFlash);

document.addEventListener('livewire:init', () => {
    window.Livewire.on('toast', (e) => toast(Array.isArray(e) ? e[0] : e));

    // Session expirée (419) ou non authentifiée (401) : toast puis retour à la connexion, jamais d'écran brut.
    window.Livewire.interceptRequest(({ onError }) => {
        onError(({ response, preventDefault }) => {
            if (response.status === 419 || response.status === 401) {
                preventDefault();
                toast({ type: 'warning', message: 'Session expirée, reconnexion nécessaire.' });
                setTimeout(() => window.location.assign('/connexion?expire=1'), 1200);
            } else if (response.status === 423) {
                preventDefault();
                window.location.assign('/verrouillage');
            } else if (response.status >= 500) {
                toast({ type: 'error', message: 'Une erreur est survenue. Réessayez dans un instant.' });
            }
        });
    });
});
