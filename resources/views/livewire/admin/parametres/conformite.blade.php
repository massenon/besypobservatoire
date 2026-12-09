<div>
    <form wire:submit="enregistrer" novalidate class="bp-card bp-card-app form-page" id="panneau-conformite" role="tabpanel" aria-labelledby="tab-conformite">
        <fieldset class="bp-fieldset" @disabled(! $peutModifier)>
            <legend class="bp-label">Durées de conservation</legend>
            <p class="bp-hint">Laissez vide pour une conservation illimitée (décision actuelle). Aucune purge automatique n'est active : ces durées sont enregistrées pour la future commande de rétention.</p>
            <div class="grid-2">
                <x-ui.lw-field name="retentionVictimes" label="Fiches de victimes (mois)" type="number" inputmode="numeric" min="6" max="600" />
                <x-ui.lw-field name="retentionMessages" label="Messages (mois)" type="number" inputmode="numeric" min="6" max="600" />
            </div>
            <x-ui.lw-field name="retentionJournal" label="Journal d'accès (mois)" type="number" inputmode="numeric" min="6" max="600" />
        </fieldset>
        <fieldset class="bp-fieldset" @disabled(! $peutModifier)>
            <legend class="bp-label">Mentions légales et droits des personnes</legend>
            <div class="grid-2">
                <x-ui.lw-field name="editeur" label="Éditeur" maxlength="190" />
                <x-ui.lw-field name="hebergeur" label="Hébergeur" maxlength="190" />
            </div>
            <div class="grid-2">
                <x-ui.lw-field name="dpo" label="Délégué à la protection des données" maxlength="190" />
                <x-ui.lw-field name="contactDroits" label="Contact pour exercer ses droits" type="email" inputmode="email" maxlength="190" />
            </div>
        </fieldset>
        @if ($peutModifier)
            <div class="form-actions"><button type="submit" class="bp-btn bp-btn-primary" wire:loading.attr="disabled" wire:target="enregistrer">Enregistrer</button></div>
        @endif
    </form>

    <section class="bp-card bp-card-app mt-6" aria-labelledby="titre-textes">
        <h2 id="titre-textes" class="mb-2">Textes de consentement</h2>
        <p class="bp-hint mb-4">Un texte publié ne se modifie pas : on publie une nouvelle version. Chaque consentement garde la version à laquelle il a été donné.</p>
        <div class="table-wrap">
            <table class="bp-table bp-table-stack">
                <caption class="sr-only">Versions des textes de consentement</caption>
                <thead><tr><th scope="col">Version</th><th scope="col">Public</th><th scope="col">Publiée le</th><th scope="col">État</th></tr></thead>
                <tbody>
                    @foreach ($textes as $t)
                        <tr wire:key="texte-{{ $t->id }}">
                            <td data-label="Version">{{ $t->version }}</td>
                            <td data-label="Public">{{ $t->type->libelle() }}</td>
                            <td data-label="Publiée le">{{ $t->publie_le?->translatedFormat('j M Y') }}</td>
                            <td data-label="État">{{ $t->actif ? 'En vigueur' : 'Remplacée' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @if ($peutModifier)
            <form wire:submit="publier" novalidate class="mt-4">
                <h3 class="mb-2">Publier une nouvelle version</h3>
                <div class="grid-2">
                    <div class="bp-field">
                        <label class="bp-label" for="f-typeTexte">Public concerné</label>
                        <select class="bp-input" id="f-typeTexte" wire:model="typeTexte">
                            <option value="standard">Adulte</option>
                            <option value="mineur">Mineur (représentant légal)</option>
                        </select>
                    </div>
                    <x-ui.lw-field name="versionTexte" label="Libellé de la version" required maxlength="20" placeholder="2027-01" />
                </div>
                <div class="bp-field">
                    <label class="bp-label" for="f-contenuTexte">Texte <span class="bp-req">(obligatoire)</span></label>
                    <textarea class="bp-input" id="f-contenuTexte" wire:model="contenuTexte" rows="6" maxlength="5000" @error('contenuTexte') aria-invalid="true" aria-describedby="f-contenuTexte-err" @enderror></textarea>
                    @error('contenuTexte') <p class="bp-error" id="f-contenuTexte-err">{{ $message }}</p> @enderror
                    <p class="bp-hint">Le texte doit être validé par un juriste avant publication.</p>
                </div>
                <div class="form-actions"><button type="submit" class="bp-btn bp-btn-primary" wire:loading.attr="disabled" wire:target="publier">Publier la version</button></div>
            </form>
        @endif
    </section>
</div>
