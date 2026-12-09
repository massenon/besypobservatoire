@props(['title' => 'Tableau de bord', 'breadcrumb' => []])
<x-layouts.base :title="$title" robots="noindex, nofollow" zone="privee">
    <div class="spectrum-line" aria-hidden="true"></div>
    <div class="app-shell" x-data="appShell" @keydown.escape.window="close" data-quick-hide-root>
        <x-layout.sidebar />
        <div class="offcanvas-overlay" x-show="open" x-cloak @click="close" aria-hidden="true"></div>
        <x-layout.offcanvas />
        <div class="app-main">
            <x-layout.topbar />
            <main id="contenu" tabindex="-1" class="app-content">
                <x-layout.breadcrumb :items="$breadcrumb" />
                {{ $slot }}
            </main>
        </div>
    </div>
    <div id="bp-neutral" class="neutral-screen" hidden
         data-lock-url="{{ route('session.masquer') }}" data-locked-url="{{ route('session.verrouillage') }}">
        <p>Document</p>
    </div>
</x-layouts.base>
