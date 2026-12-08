<x-layouts.auth title="Double authentification">
    <h1 class="mb-4">Double authentification</h1>
    @if ($errors->any())
        <div class="bp-alert bp-alert-danger" role="alert">Code invalide.</div>
    @endif
    <form method="POST" action="{{ route('two-factor.login') }}" novalidate>
        @csrf
        <x-ui.field name="code" label="Code de l'application d'authentification" autocomplete="one-time-code" inputmode="numeric" hint="Code à 6 chiffres." />
        <p class="bp-hint mb-4">Ou utilisez un code de secours :</p>
        <x-ui.field name="recovery_code" label="Code de secours" autocomplete="one-time-code" />
        <button type="submit" class="bp-btn bp-btn-primary bp-btn-block">Valider</button>
    </form>
</x-layouts.auth>
