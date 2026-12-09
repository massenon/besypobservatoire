<div>
    <x-ui.page-header titre="Paramètres" sousTitre="Réglages de l'organisation et de la sécurité. Les changements s'appliquent immédiatement." />

    <div class="tabs" role="tablist" aria-label="Catégories de paramètres">
        @foreach (['organisation' => 'Organisation', 'securite' => 'Sécurité', 'conformite' => 'Conformité', 'email' => 'E-mail', 'maintenance' => 'Maintenance'] as $cle => $libelle)
            <button type="button" class="tab-btn" role="tab" id="tab-{{ $cle }}" aria-controls="panneau-{{ $cle }}" aria-selected="{{ $onglet === $cle ? 'true' : 'false' }}" wire:click="choisirOnglet('{{ $cle }}')">{{ $libelle }}</button>
        @endforeach
    </div>

    @if ($onglet === 'organisation')
        <form wire:submit="enregistrerOrganisation" novalidate class="bp-card bp-card-app form-page" id="panneau-organisation" role="tabpanel" aria-labelledby="tab-organisation">
            <fieldset class="bp-fieldset" @disabled(! $peutModifier)>
                <legend class="bp-label">Organisation</legend>
                <div class="grid-2">
                    <x-ui.lw-field name="nomOrganisation" label="Nom de l'organisation" required maxlength="150" />
                    <x-ui.lw-field name="nomSite" label="Nom du site" required maxlength="100" />
                </div>
                <div class="grid-2">
                    <x-ui.lw-field name="siteWeb" label="Site web" type="url" inputmode="url" placeholder="https://" maxlength="190" />
                    <x-ui.lw-field name="emailContact" label="E-mail de contact" type="email" inputmode="email" maxlength="190" />
                </div>
                <div class="grid-2">
                    <x-ui.lw-field name="telephone" label="Téléphone" type="tel" inputmode="tel" placeholder="+22997000000" hint="Format international." maxlength="20" />
                    <x-ui.lw-field name="adresse" label="Adresse" maxlength="255" />
                </div>
                <div class="grid-2">
                    <x-ui.lw-field name="ville" label="Ville" maxlength="100" />
                    <x-ui.lw-field name="pays" label="Pays" maxlength="100" />
                </div>
            </fieldset>
            @if ($peutModifier)
                <div class="form-actions"><button type="submit" class="bp-btn bp-btn-primary" wire:loading.attr="disabled" wire:target="enregistrerOrganisation">Enregistrer</button></div>
            @endif
        </form>
    @elseif ($onglet === 'conformite')
        <livewire:admin.parametres.conformite />
    @elseif ($onglet === 'email')
        <livewire:admin.parametres.courriel />
    @elseif ($onglet === 'maintenance')
        <livewire:admin.parametres.maintenance />
    @else
        <form wire:submit="enregistrerSecurite" novalidate class="bp-card bp-card-app form-page" id="panneau-securite" role="tabpanel" aria-labelledby="tab-securite">
            <fieldset class="bp-fieldset" @disabled(! $peutModifier)>
                <legend class="bp-label">Sessions et connexion</legend>
                <div class="grid-2">
                    <x-ui.lw-field name="inactiviteAdmin" label="Verrouillage des administrateurs (minutes)" type="number" inputmode="numeric" required hint="Entre 5 et 60." min="5" max="60" />
                    <x-ui.lw-field name="inactivitePair" label="Verrouillage des pairs (minutes)" type="number" inputmode="numeric" required hint="Entre 5 et 120." min="5" max="120" />
                </div>
                <div class="grid-2">
                    <x-ui.lw-field name="tentativesMax" label="Échecs de connexion avant blocage" type="number" inputmode="numeric" required hint="Entre 3 et 10." min="3" max="10" />
                    <div class="bp-field">
                        <label class="bp-label" for="f-doubleFacteurPairs">Double authentification des pairs</label>
                        <select class="bp-input" id="f-doubleFacteurPairs" wire:model="doubleFacteurPairs">
                            <option value="recommande">Recommandée</option>
                            <option value="obligatoire">Obligatoire</option>
                        </select>
                        <p class="bp-hint">Toujours obligatoire pour les administrateurs.</p>
                        @error('doubleFacteurPairs') <p class="bp-error">{{ $message }}</p> @enderror
                    </div>
                </div>
            </fieldset>
            <fieldset class="bp-fieldset" @disabled(! $peutModifier)>
                <legend class="bp-label">Données</legend>
                <x-ui.lw-field name="seuilConfidentialite" label="Seuil de confidentialité des rapports" type="number" inputmode="numeric" required hint="Les effectifs inférieurs à ce seuil sont masqués dans les rapports. Entre 3 et 50." min="3" max="50" />
                <div class="bp-check-block">
                    <label class="bp-check"><input type="checkbox" wire:model="photosAutorisees" id="f-photosAutorisees"><span>Autoriser les photos des personnes accompagnées</span></label>
                </div>
            </fieldset>
            @if ($peutModifier)
                <div class="form-actions"><button type="submit" class="bp-btn bp-btn-primary" wire:loading.attr="disabled" wire:target="enregistrerSecurite">Enregistrer</button></div>
            @endif
        </form>
    @endif
</div>
