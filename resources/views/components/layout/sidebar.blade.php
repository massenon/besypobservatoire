<div class="app-sidebar on-dark">
    <a href="{{ route('tableau-de-bord') }}" wire:navigate class="side-brand" title="BESYP Observatoire">
        <x-ui.icon name="shield" /><span class="side-brand-text">BESYP Observatoire</span>
    </a>
    <x-layout.nav-items />
    <div class="side-user mt-auto p-4 text-sm">
        <p class="font-semibold">{{ auth()->user()->nomComplet() }}</p>
        <p class="opacity-80">{{ auth()->user()->libelleRole() }}</p>
    </div>
</div>
