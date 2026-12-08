<div>
    <x-ui.page-header :titre="$edition ? 'Modifier le pair' : 'Inviter un pair éducateur'"
        :sousTitre="$edition ? 'Corrigez les informations du compte. L\'adresse e-mail ne peut être changée que par un administrateur.' : 'Le pair reçoit un e-mail pour choisir son mot de passe et accepter la charte de confidentialité. Son compte reste en attente jusque-là.'" />

    <form wire:submit="enregistrer" novalidate class="bp-card bp-card-app form-page">
        @if ($errors->count() >= 3)
            <div class="bp-alert bp-alert-danger" role="alert" id="resume-erreurs" tabindex="-1">
                <p>{{ $errors->count() }} champs sont à corriger :</p>
                <ul>@foreach ($errors->keys() as $cle) <li><a href="#f-{{ $cle }}">{{ $errors->first($cle) }}</a></li> @endforeach</ul>
            </div>
        @endif

        <fieldset class="bp-fieldset">
            <legend class="bp-label">Identité</legend>
            <div class="grid-2">
                <x-ui.lw-field name="form.prenom" label="Prénom" autocomplete="off" required maxlength="80" />
                <x-ui.lw-field name="form.nom" label="Nom" autocomplete="off" required maxlength="80" />
            </div>
            <div class="bp-field">
                <label class="bp-label" for="f-form.genre">Sexe <span class="bp-req">(obligatoire)</span></label>
                <select class="bp-input" id="f-form.genre" wire:model="form.genre" required aria-required="true">
                    @foreach ($genres as $g) <option value="{{ $g->value }}">{{ $g->libelle() }}</option> @endforeach
                </select>
                @error('form.genre') <p class="bp-error">{{ $message }}</p> @enderror
            </div>
        </fieldset>

        <fieldset class="bp-fieldset">
            <legend class="bp-label">Coordonnées</legend>
            <div class="grid-2">
                <x-ui.lw-field name="form.email" label="Adresse e-mail" type="email" autocomplete="off" inputmode="email" required maxlength="190" />
                <x-ui.lw-field name="form.telephone" label="Téléphone" type="tel" autocomplete="off" inputmode="tel" placeholder="+22997000000" hint="Format international, avec l'indicatif du pays." maxlength="20" />
            </div>
            <div class="grid-2">
                <x-ui.lw-field name="form.ville" label="Ville" autocomplete="off" required maxlength="100" />
                <x-ui.lw-field name="form.pays" label="Pays" autocomplete="off" required maxlength="100" />
            </div>
            <x-ui.lw-field name="form.adresse" label="Adresse" autocomplete="off" hint="Facultative. Enregistrée chiffrée." maxlength="255" />
        </fieldset>

        <div class="form-actions">
            <a class="bp-btn bp-btn-secondary" href="{{ $edition ? route('admin.pairs.show', $ulid) : route('admin.pairs.index') }}" wire:navigate>Annuler</a>
            <button type="submit" class="bp-btn bp-btn-primary" wire:loading.attr="disabled" wire:target="enregistrer">{{ $edition ? 'Enregistrer' : 'Envoyer l\'invitation' }}</button>
        </div>
    </form>
</div>
