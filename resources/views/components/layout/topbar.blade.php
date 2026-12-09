<header class="app-topbar">
    <div class="topbar-actions">
        <button type="button" class="icon-btn burger" x-ref="burger" @click="toggle" :aria-expanded="expanded" aria-controls="offcanvas-nav" aria-label="Ouvrir le menu">
            <x-ui.icon name="menu" />
        </button>
        <a href="{{ route('tableau-de-bord') }}" wire:navigate class="brand-mobile lg:hidden"><img src="{{ asset('images/ganho/icone-appli-96.png') }}" width="96" height="96" alt="" aria-hidden="true"><span class="brand-mobile-texte">BESYPO</span></a>
    </div>
    <div class="topbar-actions">
        <livewire:partage.recherche-globale />
        <button type="button" class="icon-btn quick-hide" data-quick-hide title="Masquer l'écran maintenant (Alt+Maj+M)" aria-keyshortcuts="Alt+Shift+M">
            <x-ui.icon name="eye-off" /><span>Masquer</span>
        </button>
        @can('notifications.voir')
            <livewire:notifications.cloche />
        @endcan
        <details class="relative">
            <summary class="icon-btn list-none" aria-haspopup="menu" aria-label="{{ auth()->user()->prenom }}, menu du compte"><x-ui.icon name="user" /><span class="hidden sm:inline">{{ auth()->user()->prenom }}</span></summary>
            <div class="bp-card bp-card-app absolute right-0 mt-2 w-64 p-2 z-50" role="menu">
                <a href="{{ route('profil.securite') }}" wire:navigate class="nav-link nav-link-light" role="menuitem">Sécurité du compte</a>
                @can('notifications.voir')
                    <a href="{{ route('notifications.preferences') }}" wire:navigate class="nav-link nav-link-light" role="menuitem">Préférences de notification</a>
                @endcan
                <form method="POST" action="{{ route('logout') }}" data-logout>
                    @csrf
                    <button type="submit" class="nav-link nav-link-light nav-link-button w-full" role="menuitem">
                        <x-ui.icon name="logout" /> Se déconnecter
                    </button>
                </form>
            </div>
        </details>
    </div>
</header>
