<x-layouts.app title="Administration" :breadcrumb="[['label' => 'Tableau de bord', 'url' => route('tableau-de-bord')], ['label' => 'Administration']]">
    <div class="page-header">
        <h1>Administration</h1>
        <p class="bp-hint">Zone réservée aux administrateurs. Les modules (pairs, victimes, cas, rapports) arrivent dans les phases suivantes.</p>
    </div>
    @can('pairs.approuver')
        @php($enAttente = \App\Models\DemandeAcces::enAttente()->count())
        <div class="kpi-grid mb-6">
            <a class="kpi" href="{{ route('admin.demandes.index') }}" wire:navigate>
                <span class="kpi-title">Demandes d'inscription à traiter</span>
                <span class="kpi-value">{{ $enAttente }}</span>
            </a>
        </div>
    @endcan
    <div class="bp-card bp-card-app">
        <h2>Rôle</h2>
        <p>{{ auth()->user()->libelleRole() }}</p>
    </div>
</x-layouts.app>
