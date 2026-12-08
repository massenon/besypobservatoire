/*
 * Inscription : champ de mot de passe (afficher/masquer, indicateur de robustesse) et gestion du focus entre étapes.
 * Composants Alpine.data() sans expression complexe (build CSP).
 */
const NIVEAUX = ['Très faible', 'Faible', 'Moyen', 'Bon', 'Excellent'];

function score(valeur) {
    if (!valeur) {
        return -1;
    }
    let points = 0;
    if (valeur.length >= 12) points++;
    if (valeur.length >= 16) points++;
    if (/[a-z]/.test(valeur) && /[A-Z]/.test(valeur)) points++;
    if (/\d/.test(valeur) && /[^A-Za-z0-9]/.test(valeur)) points++;
    return Math.min(points, 4);
}

document.addEventListener('alpine:init', () => {
    window.Alpine.data('champMotDePasse', () => ({
        visible: false,
        valeur: '',
        basculer() {
            this.visible = !this.visible;
        },
        evaluer(e) {
            this.valeur = e.target.value;
        },
        get type() {
            return this.visible ? 'text' : 'password';
        },
        get pressed() {
            return this.visible ? 'true' : 'false';
        },
        get mot() {
            return this.visible ? 'Masquer' : 'Afficher';
        },
        get titre() {
            return this.visible ? 'Masquer le mot de passe' : 'Afficher le mot de passe';
        },
        get niveau() {
            return String(Math.max(score(this.valeur), 0));
        },
        get libelle() {
            const s = score(this.valeur);
            return s < 0 ? 'Force du mot de passe : saisissez-le pour l\'évaluer.' : 'Force du mot de passe : ' + NIVEAUX[s] + '.';
        },
    }));
});

function apresRendu(fn) {
    // Livewire met à jour le DOM après la réponse : on attend deux images avant de déplacer le focus.
    requestAnimationFrame(() => requestAnimationFrame(fn));
}

document.addEventListener('livewire:init', () => {
    window.Livewire.on('etape-changee', () => {
        apresRendu(() => document.getElementById('titre-etape')?.focus());
    });
    window.Livewire.on('focus-erreur', () => {
        apresRendu(() => document.querySelector('[aria-invalid="true"]')?.focus());
    });
});
