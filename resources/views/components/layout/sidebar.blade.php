<div class="app-sidebar on-dark">
    <a href="{{ route('tableau-de-bord') }}" wire:navigate class="side-brand" title="BESYPO Observatoire">
        <img src="{{ asset('images/ganho/icone-appli-96.png') }}" width="96" height="96" alt="" aria-hidden="true">
        <span class="side-brand-text">BESYPO <small>Observatoire</small></span>
    </a>
    <x-layout.nav-items />
    <div class="side-user mt-auto p-4 text-sm">
        <p class="font-semibold">{{ auth()->user()->nomComplet() }}</p>
        <p class="opacity-80">{{ auth()->user()->libelleRole() }}</p>
    </div>
</div>
