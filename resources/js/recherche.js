/*
 * Recherche globale (EX-DSH-05) : fenêtre <dialog> ouverte par le bouton ou par la touche « / » (jamais pendant une saisie ni
 * quand une autre fenêtre est ouverte). Le focus va au champ, Échap ferme, le focus revient au déclencheur. Composant Alpine.data (build CSP).
 */
document.addEventListener('alpine:init', () => {
    window.Alpine.data('rechercheGlobale', () => ({
        retour: null,
        ouvrir() {
            const dialogue = this.$refs.dialogue;
            if (!dialogue || dialogue.open) {
                return;
            }
            // Ouverte par la touche « / », rien n'a le focus : le retour se fait alors sur le bouton de recherche.
            const actif = document.activeElement;
            this.retour = actif && actif !== document.body ? actif : this.$refs.declencheur;
            dialogue.showModal();
            this.$nextTick(() => this.$refs.champ?.focus());
        },
        fermer() {
            const dialogue = this.$refs.dialogue;
            if (dialogue?.open) {
                dialogue.close();
            }
        },
        apresFermeture() {
            const cible = this.retour;
            if (cible && document.contains(cible) && typeof cible.focus === 'function') {
                cible.focus();
            }
        },
        clicFond(e) {
            if (e.target === this.$refs.dialogue) {
                this.fermer();
            }
        },
        raccourci(e) {
            if (e.key !== '/' || e.ctrlKey || e.metaKey || e.altKey || e.defaultPrevented) {
                return;
            }
            const cible = e.target;
            if (cible instanceof HTMLElement && (cible.isContentEditable || ['INPUT', 'TEXTAREA', 'SELECT'].includes(cible.tagName))) {
                return;
            }
            if (document.querySelector('dialog[open]')) {
                return;
            }
            e.preventDefault();
            this.ouvrir();
        },
    }));
});
