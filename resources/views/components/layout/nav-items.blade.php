@php
    $u = auth()->user();
    $liens = [
        ['route' => 'tableau-de-bord', 'label' => 'Tableau de bord', 'icon' => 'home', 'pattern' => 'tableau-de-bord'],
    ];
    if ($u?->estAdmin()) {
        $liens[] = ['route' => 'admin.tableau-de-bord', 'label' => 'Administration', 'icon' => 'shield', 'pattern' => 'admin.*'];
    }
    $enAttente = 0;
    if ($u?->can('pairs.approuver')) {
        $enAttente = \App\Models\DemandeAcces::enAttente()->count();
        $liens[] = ['route' => 'admin.demandes.index', 'label' => 'Demandes d\'inscription', 'icon' => 'user', 'pattern' => 'admin.demandes.*', 'count' => $enAttente];
    }
    $liens[] = ['route' => 'profil.securite', 'label' => 'Sécurité du compte', 'icon' => 'lock', 'pattern' => 'profil.*'];
@endphp
<nav aria-label="Navigation principale" class="nav-group">
    @foreach ($liens as $lien)
        <a href="{{ route($lien['route']) }}" wire:navigate.hover class="nav-link" title="{{ $lien['label'] }}"
           @if (request()->routeIs($lien['pattern'])) aria-current="page" @endif>
            <x-ui.icon :name="$lien['icon']" />
            <span class="nav-label">{{ $lien['label'] }}</span>
            @if (! empty($lien['count']))
                <span class="nav-count" aria-hidden="true">{{ $lien['count'] }}</span>
                <span class="sr-only">, {{ $lien['count'] }} à traiter</span>
            @endif
        </a>
    @endforeach
</nav>
