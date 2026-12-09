@props(['title' => 'Connexion', 'width' => '440'])
<x-layouts.base :title="$title" robots="noindex, nofollow" zone="auth">
    <div class="spectrum-line" aria-hidden="true"></div>
    <div class="auth-split">
        <aside class="auth-aside on-dark" aria-label="Présentation">
            <a href="{{ route('accueil') }}" title="BESYPO Observatoire : accueil" class="inline-block">
                <img class="auth-logo" src="{{ asset('images/ganho/logo-lettres-blanches-416w.webp') }}" width="416" height="119" alt="GANXÔ, logo" title="GANXÔ">
            </a>
            <div>
                <p class="gn-eyebrow">BESYPO Observatoire</p>
                <p class="auth-aside-title">Accompagner chaque personne, en toute confidentialité.</p>
                <p class="auth-aside-text">Suivi des violences basées sur le genre par les pairs éducateurs et les administrateurs de BESYP.</p>
            </div>
            <div class="auth-aside-foot">
                <div class="gn-arch">
                    <img src="{{ asset('images/ganho/photo-amitie.webp') }}" width="640" height="960" loading="lazy" decoding="async"
                         alt="Deux amies qui s'enlacent en souriant, sur fond rouge" title="Deux amies qui s'enlacent en souriant">
                </div>
            </div>
            <div class="auth-stripes" aria-hidden="true"></div>
        </aside>
        <div class="auth-wrap">
            <div @class(['auth-card', 'auth-card-wide' => (int) $width > 440])>
                <p class="auth-brand"><a href="{{ route('accueil') }}" title="BESYPO Observatoire : accueil"><img src="{{ asset('images/ganho/logo-couleur-416w.webp') }}" width="416" height="132" alt="GANXÔ, logo" title="GANXÔ"></a></p>
                <main id="contenu" tabindex="-1">
                    {{ $slot }}
                </main>
                @if (config('besypo.contact_email'))
                    <p class="mt-6 text-center bp-hint">Besoin d'aide ? <a href="mailto:{{ config('besypo.contact_email') }}">{{ config('besypo.contact_email') }}</a></p>
                @endif
            </div>
        </div>
    </div>
</x-layouts.base>
