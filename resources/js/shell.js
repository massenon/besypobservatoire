/* Composants Alpine du gabarit application (burger / offcanvas), compatibles avec le build CSP. */
document.addEventListener('alpine:init', () => {
    window.Alpine.data('appShell', () => ({
        open: false,
        toggle() {
            this.open = !this.open;
        },
        close() {
            if (this.open) {
                this.open = false;
                this.$nextTick(() => this.$refs.burger?.focus());
            }
        },
        get expanded() {
            return this.open ? 'true' : 'false';
        },
    }));
});

// Après chaque navigation Livewire : focus sur le <h1> et annonce de la page (LAYOUT_INSTRUCTION §4).
document.addEventListener('livewire:navigated', () => {
    const h1 = document.querySelector('main h1');
    if (h1) {
        h1.setAttribute('tabindex', '-1');
        h1.focus({ preventScroll: false });
    }
});

// Une page privée restaurée depuis le cache arrière/avant est rechargée (pas de données affichées après déconnexion).
window.addEventListener('pageshow', (e) => {
    if (e.persisted && document.body.dataset.zone === 'privee') {
        window.location.reload();
    }
});

// Déconnexion : signale aux autres onglets du même navigateur.
document.addEventListener('submit', (e) => {
    if (e.target instanceof HTMLFormElement && e.target.dataset.logout !== undefined) {
        try {
            localStorage.setItem('bp-logout', String(Date.now()));
        } catch {
            // Stockage indisponible : sans effet.
        }
    }
});
window.addEventListener('storage', (e) => {
    if (e.key === 'bp-logout' && document.body.dataset.zone === 'privee') {
        window.location.assign('/connexion');
    }
});

document.addEventListener('alpine:init', () => {
    window.Alpine.data('publicNav', () => ({
        open: false,
        toggle() {
            this.open = !this.open;
        },
        close() {
            if (this.open) {
                this.open = false;
                this.$refs.burger?.focus();
            }
        },
        get expanded() {
            return this.open ? 'true' : 'false';
        },
        get navClass() {
            return this.open ? '!flex absolute left-4 right-4 top-[72px] flex-col bg-night p-4 rounded-2xl z-50' : '';
        },
    }));
});

// Fenêtre modale <dialog> pilotée par Livewire : ouverte à l'insertion, `fermer` informe le composant (Échap, fermeture native).
document.addEventListener('alpine:init', () => {
    window.Alpine.data('modaleDialog', () => ({
        retour: null,
        init() {
            this.retour = document.activeElement;
            if (!this.$el.open) {
                this.$el.showModal();
            }
        },
        fermer() {
            this.$wire?.annuler?.();
        },
        destroy() {
            const cible = this.retour;
            if (cible && document.contains(cible) && typeof cible.focus === 'function') {
                cible.focus();
            }
        },
    }));
});
