<x-layouts.auth title="Mot de passe oublié">
    <h1 class="mb-4">Mot de passe oublié</h1>
    @if (session('status'))
        <div class="bp-alert bp-alert-success" role="status">{{ session('status') }}</div>
    @endif
    <form method="POST" action="{{ route('password.email') }}" novalidate>
        @csrf
        <x-ui.field name="email" label="Adresse e-mail" type="email" autocomplete="email" :required="true" hint="Si un compte correspond, un lien valable 60 minutes vous sera envoyé." />
        <button type="submit" class="bp-btn bp-btn-primary bp-btn-block">Envoyer le lien</button>
    </form>
    <p class="mt-4 text-center"><a href="{{ route('login') }}">Retour à la connexion</a></p>
</x-layouts.auth>
