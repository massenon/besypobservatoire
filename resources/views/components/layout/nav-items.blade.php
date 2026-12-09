@php
    $u = auth()->user();
    $liens = [
        ['route' => 'tableau-de-bord', 'label' => 'Tableau de bord', 'icon' => 'home', 'pattern' => 'tableau-de-bord'],
    ];
    if ($u?->estAdmin()) {
        $liens[] = ['route' => 'admin.tableau-de-bord', 'label' => 'Administration', 'icon' => 'shield', 'pattern' => 'admin.tableau-de-bord'];
    }
    $enAttente = 0;
    if ($u?->can('pairs.approuver')) {
        $enAttente = \App\Models\DemandeAcces::enAttente()->count();
        $liens[] = ['route' => 'admin.demandes.index', 'label' => 'Demandes d\'inscription', 'icon' => 'user', 'pattern' => 'admin.demandes.*', 'count' => $enAttente];
    }
    if ($u?->can('pairs.voir')) {
        $liens[] = ['route' => 'admin.pairs.index', 'label' => 'Pairs éducateurs', 'icon' => 'users', 'pattern' => 'admin.pairs.*'];
    }
    if ($u?->can('victimes.voir')) {
        $zoneVictimes = $u->estAdmin() ? 'admin' : 'pair';
        $liens[] = ['route' => $zoneVictimes.'.victimes.index', 'label' => $u->estAdmin() ? 'Victimes' : 'Mes victimes', 'icon' => 'user', 'pattern' => $zoneVictimes.'.victimes.*'];
    }
    if ($u?->can('cas.voir')) {
        $zoneCas = $u->estAdmin() ? 'admin' : 'pair';
        $liens[] = ['route' => $zoneCas.'.cas.index', 'label' => $u->estAdmin() ? 'Cas' : 'Mes cas', 'icon' => 'folder', 'pattern' => $zoneCas.'.cas.*'];
    }
    if ($u?->can('rapports.voir')) {
        $zoneRap = $u->estAdmin() ? 'admin' : 'pair';
        $liens[] = ['route' => $zoneRap.'.rapports.index', 'label' => 'Rapports', 'icon' => 'chart', 'pattern' => $zoneRap.'.rapports.*'];
    }
    $nbMessages = 0;
    if ($u?->can('chat.voir')) {
        $nbMessages = app(\App\Services\Messagerie\CompteursNavigation::class)->messagesNonLus($u);
        $liens[] = ['route' => 'messages.index', 'label' => 'Messagerie', 'icon' => 'message', 'pattern' => 'messages.*', 'messages' => true];
    }
    if ($u?->can('notifications.voir')) {
        $liens[] = ['route' => 'notifications.index', 'label' => 'Notifications', 'icon' => 'bell', 'pattern' => 'notifications.*'];
    }
    if ($u?->estAdmin() && $u->can('referentiels.voir')) {
        $liens[] = ['route' => 'admin.referentiels.index', 'label' => 'Référentiels', 'icon' => 'cog', 'pattern' => 'admin.referentiels.*'];
    }
    if ($u?->can('parametres.voir')) {
        $liens[] = ['route' => 'admin.parametres.index', 'label' => 'Paramètres', 'icon' => 'cog', 'pattern' => 'admin.parametres.*'];
    }
    $liens[] = ['route' => 'profil.securite', 'label' => 'Sécurité du compte', 'icon' => 'lock', 'pattern' => 'profil.*'];
@endphp
<nav aria-label="Navigation principale" class="nav-group">
    @foreach ($liens as $lien)
        <a href="{{ route($lien['route']) }}" wire:navigate.hover class="nav-link" title="{{ $lien['label'] }}"
           @if (request()->routeIs($lien['pattern'])) aria-current="page" @endif>
            <x-ui.icon :name="$lien['icon']" />
            <span class="nav-label">{{ $lien['label'] }}</span>
            @if (! empty($lien['messages']))
                <span class="contents" x-data="compteurMessages" data-n="{{ $nbMessages }}" @compteurs.window="maj">
                    <span class="nav-count" x-show="visible" x-text="texte" aria-hidden="true" @if ($nbMessages === 0) x-cloak @endif>{{ $nbMessages > 99 ? '99+' : $nbMessages }}</span>
                    <span class="sr-only" x-text="libelle">{{ $nbMessages > 0 ? ', '.$nbMessages.($nbMessages > 1 ? ' non lus' : ' non lu') : '' }}</span>
                </span>
            @endif
            @if (! empty($lien['count']))
                <span class="nav-count" aria-hidden="true">{{ $lien['count'] }}</span>
                <span class="sr-only">, {{ $lien['count'] }} à traiter</span>
            @endif
        </a>
    @endforeach
</nav>
