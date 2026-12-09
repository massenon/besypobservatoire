<div id="offcanvas-nav" class="offcanvas on-dark" x-show="open" x-cloak x-trap.noscroll="open" role="dialog" aria-modal="true" aria-label="Menu de navigation">
    <div class="flex items-center justify-between p-3">
        <span class="side-brand"><img src="{{ asset('images/ganho/icone-appli-96.png') }}" width="96" height="96" alt="" aria-hidden="true"><span class="side-brand-text">BESYPO <small>Observatoire</small></span></span>
        <button type="button" class="icon-btn" @click="close" aria-label="Fermer le menu">
            <x-ui.icon name="close" />
        </button>
    </div>
    <div @click="close">
        <x-layout.nav-items />
    </div>
</div>
