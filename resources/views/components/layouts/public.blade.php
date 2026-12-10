@props(['title' => 'Accueil', 'description' => '', 'robots' => 'index, follow', 'jsonld' => []])
<x-layouts.base :title="$title" :description="$description" :robots="$robots" :jsonld="$jsonld" zone="publique">
    <header class="pub-header on-dark" x-data="publicNav" @keydown.escape.window="close">
        <div class="pub-container flex items-center justify-between py-3">
            <a href="{{ route('accueil') }}" wire:navigate class="pub-logo" title="BESYPO Observatoire : accueil">
                <img src="{{ asset('images/ganho/logo-lettres-blanches-416w.webp') }}" width="416" height="119" alt="GANXÔ, logo" title="GANXÔ">
                <span class="pub-logo-name">BESYPO<br>Observatoire</span>
            </a>
            <button type="button" class="icon-btn md:hidden" x-ref="burger" @click="toggle" :aria-expanded="expanded" aria-controls="menu-public" aria-label="Menu">
                <x-ui.icon name="menu" />
            </button>
            <nav id="menu-public" aria-label="Navigation principale" class="hidden md:flex items-center gap-2" :class="navClass">
                <a href="{{ route('accueil') }}" wire:navigate class="nav-link" @if (request()->routeIs('accueil')) aria-current="page" @endif>Accueil</a>
                @auth
                    <a href="{{ route('tableau-de-bord') }}" wire:navigate class="bp-btn bp-btn-sm bp-btn-light">Mon espace</a>
                @else
                    <a href="{{ route('login') }}" class="bp-btn bp-btn-sm bp-btn-light">Connexion</a>
                @endauth
            </nav>
        </div>
    </header>
    <div class="spectrum-line" aria-hidden="true"></div>
    <main id="contenu" tabindex="-1">
        {{ $slot }}
    </main>
    <footer class="pub-footer on-dark">
        <div class="pub-container">
            <p>Plateforme réservée au personnel de BESYP (Bénin Synergies PLUS). Aucune donnée n'est publiée.</p>
        </div>
    </footer>
    <x-ui.consent />
</x-layouts.base>
