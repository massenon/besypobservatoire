<div>
    <form wire:submit="enregistrer" novalidate class="bp-card bp-card-app form-page" id="panneau-email" role="tabpanel" aria-labelledby="tab-email">
        <fieldset class="bp-fieldset" @disabled(! $peutModifier)>
            <legend class="bp-label">Expéditeur</legend>
            <div class="grid-2">
                <x-ui.lw-field name="expediteur" label="Adresse de l'expéditeur" type="email" inputmode="email" maxlength="190" :hint="'Vide : l\'adresse du serveur est utilisée ('.$defaut.').'" />
                <x-ui.lw-field name="nomAffichage" label="Nom d'affichage" maxlength="100" />
            </div>
        </fieldset>
        <p class="bp-hint">Transport actif : <strong>{{ $transport }}</strong>. Les identifiants du serveur de messagerie sont réglés dans le fichier .env du serveur et ne sont jamais affichés ici.</p>
        @if ($peutModifier)
            <div class="form-actions">
                <button type="button" class="bp-btn bp-btn-secondary" wire:click="tester" wire:loading.attr="disabled" wire:target="tester">Envoyer un message de test</button>
                <button type="submit" class="bp-btn bp-btn-primary" wire:loading.attr="disabled" wire:target="enregistrer">Enregistrer</button>
            </div>
        @endif
    </form>
</div>
