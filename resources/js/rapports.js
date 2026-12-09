/*
 * Rapports (phase 7) : graphique Chart.js en chargement DIFFÉRÉ (la bibliothèque n'est téléchargée que lorsque le graphique entre dans
 * la fenêtre) et déclenchement du téléchargement d'un export par URL signée. Aucune expression inline : composant Alpine.data (build CSP).
 * Le graphique est décoratif : les mêmes valeurs sont dans le tableau, qui est toujours affiché (alternative tabulaire).
 */
document.addEventListener('alpine:init', () => {
    window.Alpine.data('graphiqueRapport', () => ({
        graphique: null,
        observateur: null,
        init() {
            const zone = this.$el;
            if (!('IntersectionObserver' in window)) {
                this.dessiner();
                return;
            }
            this.observateur = new IntersectionObserver((entrees) => {
                if (entrees.some((e) => e.isIntersecting)) {
                    this.observateur.disconnect();
                    this.dessiner();
                }
            });
            this.observateur.observe(zone);
        },
        async dessiner() {
            let donnees;
            try {
                donnees = JSON.parse(this.$el.dataset.graphique ?? '');
            } catch {
                return;
            }
            const canvas = this.$el.querySelector('canvas');
            if (!canvas) {
                return;
            }
            const { default: Chart } = await import('chart.js/auto');
            const style = getComputedStyle(document.documentElement);
            const couleur = (nom, secours) => style.getPropertyValue(nom).trim() || secours;
            const encre = couleur('--gn-ink-3', '#55506b');
            this.graphique = new Chart(canvas, {
                type: 'bar',
                data: {
                    labels: donnees.libelles,
                    datasets: [{
                        label: donnees.serie,
                        data: donnees.valeurs.map((v) => (v === null ? 0 : v)),
                        backgroundColor: couleur('--gn-indigo', '#2b33c9'),
                        borderRadius: 4,
                    }],
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    animation: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? false : undefined,
                    plugins: { legend: { display: false } },
                    scales: {
                        x: { ticks: { color: encre, maxRotation: 60, autoSkip: true } },
                        y: { beginAtZero: true, ticks: { color: encre, precision: 0 } },
                    },
                },
            });
        },
        destroy() {
            this.observateur?.disconnect();
            this.graphique?.destroy();
        },
    }));
});

document.addEventListener('livewire:init', () => {
    window.Livewire.on('telecharger', (evenement) => {
        const url = Array.isArray(evenement) ? evenement[0]?.url : evenement?.url;
        if (typeof url !== 'string' || !url.startsWith(window.location.origin + '/exports/')) {
            return;
        }
        const lien = document.createElement('a');
        lien.href = url;
        lien.rel = 'noopener';
        lien.hidden = true;
        document.body.append(lien);
        lien.click();
        lien.remove();
    });
});
