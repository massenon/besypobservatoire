<div>
    <div class="page-header">
        <h1>Bonjour {{ $user->prenom }}</h1>
        <p class="bp-hint">{{ $user->libelleRole() }}</p>
    </div>

    @if ($user->doitActiverDoubleFacteur())
        <div class="bp-alert bp-alert-danger" role="alert">La double authentification est obligatoire pour votre rôle.</div>
    @endif

    <div class="kpi-grid">
        <a class="kpi" href="{{ route('profil.securite') }}" wire:navigate>
            <h2 class="kpi-title">Double authentification</h2>
            <p class="kpi-value">{{ $user->aDoubleFacteur() ? 'Activée' : 'Inactive' }}</p>
        </a>
        <div class="kpi">
            <h2 class="kpi-title">Masquage rapide</h2>
            <p>Bouton « Masquer » ou <kbd>Alt</kbd> + <kbd>Maj</kbd> + <kbd>M</kbd> : l'écran est remplacé par une page neutre et la session est verrouillée.</p>
        </div>
    </div>
</div>
