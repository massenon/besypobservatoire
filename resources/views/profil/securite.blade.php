@php($u = auth()->user())
<x-layouts.app title="Sécurité du compte" :breadcrumb="[['label' => 'Tableau de bord', 'url' => route('tableau-de-bord')], ['label' => 'Sécurité du compte']]">
    <div class="page-header">
        <h1>Sécurité du compte</h1>
    </div>

    @if (session('status') === 'two-factor-authentication-enabled')
        <div class="bp-alert bp-alert-info" role="status">Scannez le QR code avec votre application d'authentification, puis saisissez le code pour confirmer.</div>
    @elseif (session('status') === 'two-factor-authentication-confirmed')
        <div class="bp-alert bp-alert-success" role="status">Double authentification activée. Conservez vos codes de secours.</div>
    @endif

    <section class="bp-card bp-card-app" aria-labelledby="titre-2fa">
        <h2 id="titre-2fa">Double authentification (TOTP)</h2>
        @if ($u->doitActiverDoubleFacteur())
            <p class="bp-alert bp-alert-danger" role="alert">Obligatoire pour votre rôle : tant qu'elle n'est pas active, aucune autre page n'est accessible.</p>
        @endif

        @if (! $u->two_factor_secret)
            <form method="POST" action="{{ route('two-factor.enable') }}">
                @csrf
                <button type="submit" class="bp-btn bp-btn-primary">Activer la double authentification</button>
            </form>
        @elseif (! $u->two_factor_confirmed_at)
            <div class="my-4">{!! $u->twoFactorQrCodeSvg() !!}</div>
            <p class="bp-hint">Clé de configuration manuelle : <code>{{ decrypt($u->two_factor_secret) }}</code></p>
            <form method="POST" action="{{ route('two-factor.confirm') }}" class="mt-4">
                @csrf
                <x-ui.field name="code" label="Code à 6 chiffres" autocomplete="one-time-code" inputmode="numeric" :required="true" />
                <button type="submit" class="bp-btn bp-btn-primary">Confirmer</button>
            </form>
        @else
            <p class="mb-4"><span class="bp-badge bp-badge-clos">Activée</span></p>
            <h3>Codes de secours</h3>
            <p class="bp-hint">Chaque code ne sert qu'une fois. Conservez-les hors de cet appareil.</p>
            <ul class="my-3 grid gap-1 font-mono">
                @foreach ($u->recoveryCodes() as $code)
                    <li>{{ $code }}</li>
                @endforeach
            </ul>
            @unless ($u->estAdmin())
                <form method="POST" action="{{ route('two-factor.disable') }}">
                    @csrf
                    @method('DELETE')
                    <x-ui.confirm-btn submit class="bp-btn bp-btn-danger" :config="['titre' => 'Désactiver la double authentification ?', 'texte' => 'Votre compte sera moins protégé : un mot de passe volé suffira pour vous connecter.', 'confirmer' => 'Désactiver', 'danger' => true]">Désactiver</x-ui.confirm-btn>
                </form>
            @endunless
        @endif
    </section>

    <livewire:profil.photo />

    <section class="bp-card bp-card-app mt-6" aria-labelledby="titre-appareils">
        <h2 id="titre-appareils">Appareils connectés</h2>
        <p class="bp-hint mb-4">Déconnecte tous vos autres navigateurs et appareils (y compris ceux enregistrés par « Se souvenir de moi »). Cet appareil reste connecté.</p>
        <form method="POST" action="{{ route('profil.autres-appareils') }}" novalidate>
            @csrf
            @php($erreur = $errors->appareils->first('password'))
            <div class="bp-field">
                <label class="bp-label" for="password-appareils">Mot de passe actuel <span class="bp-req">(obligatoire)</span></label>
                <input class="bp-input" id="password-appareils" name="password" type="password" autocomplete="current-password" required aria-required="true"
                       @if ($erreur) aria-invalid="true" aria-describedby="password-appareils-err" @endif>
                @if ($erreur) <p class="bp-error" id="password-appareils-err" role="alert">{{ $erreur }}</p> @endif
            </div>
            <x-ui.confirm-btn submit class="bp-btn bp-btn-secondary" :config="['titre' => 'Déconnecter vos autres appareils ?', 'texte' => 'Tous vos autres navigateurs et appareils seront déconnectés. Cet appareil reste connecté.', 'confirmer' => 'Déconnecter']">Déconnecter mes autres appareils</x-ui.confirm-btn>
        </form>
    </section>
</x-layouts.app>
