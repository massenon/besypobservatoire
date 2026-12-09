{{-- Écran de verrouillage. Après un masquage rapide, l'apparence est neutre (sans nom de l'application). --}}
@if ($masque)
    <x-layouts.base title="Document" robots="noindex, nofollow" zone="auth" :neutre="true">
        <main id="contenu" tabindex="-1" class="auth-wrap">
            <form method="POST" action="{{ route('session.deverrouiller') }}" novalidate class="auth-card">
                @csrf
                <h1 class="mb-4">Document</h1>
                <x-ui.field name="password" label="Mot de passe" type="password" autocomplete="current-password" :required="true" />
                <button type="submit" class="bp-btn bp-btn-primary bp-btn-block">Ouvrir</button>
            </form>
        </main>
    </x-layouts.base>
@else
    <x-layouts.auth title="Session verrouillée">
        <p class="lock-icon" aria-hidden="true"><x-ui.icon name="lock" /></p>
        <h1 class="mb-4">Session verrouillée</h1>
        <p class="bp-hint mb-4">Votre session a été verrouillée. Saisissez votre mot de passe pour continuer.</p>
        <form method="POST" action="{{ route('session.deverrouiller') }}" novalidate>
            @csrf
            <x-ui.field name="password" label="Mot de passe" type="password" autocomplete="current-password" :required="true" />
            <button type="submit" class="bp-btn bp-btn-primary bp-btn-block">Déverrouiller</button>
        </form>
        <form method="POST" action="{{ route('logout') }}" class="mt-3" data-logout>
            @csrf
            <button type="submit" class="bp-btn bp-btn-secondary bp-btn-block">Se déconnecter</button>
        </form>
    </x-layouts.auth>
@endif
