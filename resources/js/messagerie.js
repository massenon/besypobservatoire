/*
 * Messagerie et notifications : composants Alpine compatibles avec le build CSP (aucune expression inline complexe).
 * - sondage : actualisation périodique d'un composant Livewire. ARRÊTÉ quand l'onglet est masqué (aucune requête), repris à l'instant
 *   où il redevient visible ; adaptatif (délai de base, puis plus lent tant que rien ne change, retour au rythme de base à l'activité).
 * - filScroll : garde le bas du fil visible quand de nouveaux messages arrivent, sans arracher la lecture d'un ancien message.
 * - composeur : Entrée envoie, Maj+Entrée fait un saut de ligne.
 * - compteurMessages : pastille de la barre latérale, mise à jour par l'événement `compteurs` de la cloche.
 */
document.addEventListener('alpine:init', () => {
    window.Alpine.data('sondage', () => ({
        timer: null,
        delai: 5000,
        base: 5000,
        max: 5000,
        methode: '$refresh',
        derniere: null,
        enCours: false,
        init() {
            const d = this.$el.dataset;
            this.base = parseInt(d.base || '5000', 10);
            this.max = Math.max(this.base, parseInt(d.max || String(this.base), 10));
            this.methode = d.methode || '$refresh';
            this.delai = this.base;
            this.derniere = d.version ?? null;
            this.planifier();
        },
        planifier() {
            clearTimeout(this.timer);
            this.timer = null;
            if (document.hidden) {
                return; // onglet masqué : aucune requête, `reveil` reprendra
            }
            this.timer = setTimeout(() => this.tick(), this.delai);
        },
        async tick() {
            this.timer = null;
            if (document.hidden || this.enCours || !this.$el.isConnected) {
                return this.planifier();
            }
            // Élément non rendu (barre latérale repliée) : pas de requête inutile.
            if (this.$el.offsetParent === null && getComputedStyle(this.$el).position !== 'fixed') {
                return this.planifier();
            }
            this.enCours = true;
            try {
                if (this.methode === '$refresh') {
                    await this.$wire.$refresh();
                } else {
                    await this.$wire[this.methode]();
                }
            } catch {
                // Réseau indisponible : on réessaie plus tard, sans bruit.
            }
            this.enCours = false;
            const v = this.$el.dataset.version ?? null;
            if (v !== this.derniere) {
                this.derniere = v;
                this.delai = this.base;
            } else {
                this.delai = Math.min(this.max, Math.round(this.delai * 1.5));
            }
            this.planifier();
        },
        reveil() {
            if (!document.hidden) {
                this.delai = this.base;
                clearTimeout(this.timer);
                this.timer = setTimeout(() => this.tick(), 50);
            } else {
                clearTimeout(this.timer);
                this.timer = null;
            }
        },
        activite() {
            this.delai = this.base;
        },
        destroy() {
            clearTimeout(this.timer);
        },
    }));

    window.Alpine.data('filScroll', () => ({
        observateur: null,
        procheDuBas: true,
        init() {
            const el = this.$el;
            this.bas();
            el.addEventListener('scroll', () => {
                this.procheDuBas = el.scrollHeight - el.scrollTop - el.clientHeight < 80;
            });
            this.observateur = new MutationObserver(() => {
                if (this.procheDuBas) {
                    this.bas();
                }
            });
            this.observateur.observe(el, { childList: true, subtree: true });
        },
        bas() {
            this.$el.scrollTop = this.$el.scrollHeight;
        },
        destroy() {
            this.observateur?.disconnect();
        },
    }));

    window.Alpine.data('composeur', () => ({
        entree(e) {
            if (e.shiftKey || e.isComposing) {
                return;
            }
            e.preventDefault();
            const formulaire = this.$el.closest('form');
            if (formulaire && this.$el.value.trim() !== '') {
                formulaire.requestSubmit();
            }
        },
    }));

    window.Alpine.data('compteurMessages', () => ({
        n: 0,
        init() {
            this.n = parseInt(this.$el.dataset.n || '0', 10);
        },
        maj(e) {
            const d = e.detail || {};
            const valeur = typeof d.messages === 'number' ? d.messages : Array.isArray(d) && d[0] ? d[0].messages : null;
            if (typeof valeur === 'number') {
                this.n = valeur;
            }
        },
        get visible() {
            return this.n > 0;
        },
        get texte() {
            return this.n > 99 ? '99+' : String(this.n);
        },
        get libelle() {
            return this.n > 0 ? ', ' + this.n + (this.n > 1 ? ' non lus' : ' non lu') : '';
        },
    }));
});
