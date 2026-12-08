<x-layouts.auth title="Confirmer le mot de passe">
    <h1 class="mb-4">Confirmez votre mot de passe</h1>
    <p class="bp-hint mb-4">Cette action sensible demande de saisir à nouveau votre mot de passe.</p>
    <form method="POST" action="{{ route('password.confirm') }}" novalidate>
        @csrf
        <x-ui.field name="password" label="Mot de passe" type="password" autocomplete="current-password" :required="true" />
        <button type="submit" class="bp-btn bp-btn-primary bp-btn-block">Confirmer</button>
    </form>
</x-layouts.auth>
