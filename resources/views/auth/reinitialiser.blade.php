<x-layouts.auth title="Nouveau mot de passe">
    <h1 class="mb-4">Nouveau mot de passe</h1>
    <form method="POST" action="{{ route('password.update') }}" novalidate>
        @csrf
        <input type="hidden" name="token" value="{{ $request->route('token') }}">
        <x-ui.field name="email" label="Adresse e-mail" type="email" autocomplete="username" :required="true" :value="$request->query('email')" />
        <x-ui.field name="password" label="Nouveau mot de passe" type="password" autocomplete="new-password" :required="true" hint="12 caractères minimum. Le collage est autorisé." />
        <x-ui.field name="password_confirmation" label="Confirmer le mot de passe" type="password" autocomplete="new-password" :required="true" />
        <button type="submit" class="bp-btn bp-btn-primary bp-btn-block">Enregistrer</button>
    </form>
</x-layouts.auth>
