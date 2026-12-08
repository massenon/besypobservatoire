<x-layouts.auth title="Connexion">
    <h1 class="mb-4">Connexion</h1>
    @if (request('expire'))
        <div class="bp-alert bp-alert-info" role="status">Votre session a expiré. Reconnectez-vous.</div>
    @endif
    @if (session('status'))
        <div class="bp-alert bp-alert-success" role="status">{{ session('status') }}</div>
    @endif
    @if ($errors->any())
        <div class="bp-alert bp-alert-danger" role="alert">{{ $errors->first('email') ?: 'Identifiants invalides ou compte indisponible.' }}</div>
    @endif
    <form method="POST" action="{{ route('login.store') }}" novalidate>
        @csrf
        <x-ui.field name="email" label="Adresse e-mail" type="email" autocomplete="username" :required="true" />
        <x-ui.field name="password" label="Mot de passe" type="password" autocomplete="current-password" :required="true" />
        <label class="bp-check"><input type="checkbox" name="remember" value="1"> Se souvenir de moi</label>
        <p class="bp-hint mb-4">Sur un appareil personnel uniquement. La session reste protégée par la double authentification pour les administrateurs.</p>
        <button type="submit" class="bp-btn bp-btn-primary bp-btn-block">Se connecter</button>
    </form>
    <p class="mt-4 text-center"><a href="{{ route('password.request') }}">Mot de passe oublié ?</a></p>
    <p class="mt-2 text-center">Pair éducateur sans compte ? <a href="{{ route('inscription') }}">Demander l'accès</a></p>
</x-layouts.auth>
