@props(['title' => 'Connexion', 'width' => '440'])
<x-layouts.base :title="$title" robots="noindex, nofollow" zone="auth">
    <div class="auth-wrap">
        <div @class(['auth-card', 'auth-card-wide' => (int) $width > 440])>
            <p class="mb-6 text-center"><a href="{{ route('accueil') }}" class="pub-logo pub-logo-dark" title="BESYP Observatoire : accueil">BESYP Observatoire</a></p>
            <main id="contenu" tabindex="-1">
                {{ $slot }}
            </main>
            @if (config('besypo.contact_email'))
                <p class="mt-6 text-center bp-hint">Besoin d'aide ? <a href="mailto:{{ config('besypo.contact_email') }}">{{ config('besypo.contact_email') }}</a></p>
            @endif
        </div>
    </div>
</x-layouts.base>
