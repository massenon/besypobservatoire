<div>
    @php
        $etapes = $edition ? [1 => 'Identité', 2 => 'Contact et localisation'] : [1 => 'Identité', 2 => 'Contact et localisation', 3 => 'Consentement', 4 => 'Pièces', 5 => 'Récapitulatif'];
        $retour = $edition ? route($zone.'.victimes.show', $ulid) : route($zone.'.victimes.index');
        $enter = fn (string $cle) => $errors->first($cle);
    @endphp
    <x-ui.page-header :titre="$edition ? 'Modifier la fiche' : 'Enregistrer une personne accompagnée'"
        :sousTitre="$edition ? 'Corrigez les informations. Les modifications sont journalisées (noms des champs seulement).' : 'Ne collectez que ce qui est utile à l\'accompagnement. Le consentement de la personne est obligatoire.'" />

    <ol class="steps" aria-label="Progression">
        @foreach ($etapes as $numero => $libelle)
            <li @if ($step === $numero) aria-current="step" @endif @class(['steps-item', 'is-done' => $step > $numero, 'is-current' => $step === $numero])>
                <span class="steps-num" aria-hidden="true">{{ $numero }}</span>
                <span class="steps-label"><span class="sr-only">Étape {{ $numero }} sur {{ $maxEtape }} : </span>{{ $libelle }}</span>
            </li>
        @endforeach
    </ol>
    <p class="sr-only" role="status" aria-live="polite">Étape {{ $step }} sur {{ $maxEtape }} : {{ $etapes[$step] }}</p>

    @error('general') <div class="bp-alert bp-alert-danger" role="alert">{{ $message }}</div> @enderror

    <form wire:submit="{{ $step < $maxEtape ? 'suivant' : 'enregistrer' }}" novalidate class="bp-card bp-card-app form-page" wire:key="etape-{{ $step }}">
        <h2 id="titre-etape" tabindex="-1" class="mb-4">Étape {{ $step }} : {{ $etapes[$step] }}</h2>

        @if ($step === 1)
            <div class="grid-2">
                <x-ui.lw-field name="form.prenom" label="Prénom" autocomplete="off" required maxlength="100" />
                <x-ui.lw-field name="form.nom" label="Nom" autocomplete="off" required maxlength="100" />
            </div>
            <div class="grid-2">
                <div class="bp-field">
                    <label class="bp-label" for="f-form.genre">Genre <span class="bp-req">(obligatoire)</span></label>
                    <select class="bp-input" id="f-form.genre" wire:model="form.genre">
                        @foreach ($genres as $g) <option value="{{ $g->value }}">{{ $g->libelle() }}</option> @endforeach
                    </select>
                    @error('form.genre') <p class="bp-error">{{ $message }}</p> @enderror
                </div>
                <div class="bp-field">
                    <label class="bp-label" for="f-form.situation">Situation matrimoniale</label>
                    <select class="bp-input" id="f-form.situation" wire:model="form.situation">
                        @foreach ($situations as $s) <option value="{{ $s->value }}">{{ $s->libelle() }}</option> @endforeach
                    </select>
                </div>
            </div>
            <div class="grid-2">
                <x-ui.lw-field name="form.dateNaissance" label="Date de naissance" type="date" hint="Facultative. Chiffrée. Sert à calculer la tranche d'âge." :live="true" />
                <div class="bp-field">
                    <label class="bp-label" for="f-form.trancheAge">Tranche d'âge (si la date est inconnue)</label>
                    <select class="bp-input" id="f-form.trancheAge" wire:model.live="form.trancheAge" @disabled($form->dateNaissance !== '')>
                        @foreach ($tranches as $t) <option value="{{ $t->value }}">{{ $t->libelle() }}</option> @endforeach
                    </select>
                    @error('form.trancheAge') <p class="bp-error">{{ $message }}</p> @enderror
                </div>
            </div>
            <x-ui.lw-field name="form.profession" label="Profession" autocomplete="off" maxlength="120" />
            @if ($tranche === \App\Domain\Enums\TrancheAge::Moins15)
                <div class="bp-alert bp-alert-warning" role="status">Cette personne a moins de 15 ans : vérifiez l'âge et prévenez un administrateur. Le dossier est protégé et soumis à des règles renforcées.</div>
            @elseif ($mineur)
                <div class="bp-alert bp-alert-info" role="status">Personne mineure : le consentement est celui du représentant légal. Aucune photo, aucune donnée d'orientation ni d'identité de genre.@if (! $peutMineurs) <strong> Votre formation « mineurs » n'est pas attestée : vous ne pourrez pas enregistrer cette fiche.</strong>@endif</div>
            @elseif ($tranche === \App\Domain\Enums\TrancheAge::NonPrecise)
                <p class="bp-hint">Âge non précisé : la fiche sera signalée « âge à vérifier ».</p>
            @endif
        @elseif ($step === 2)
            <div class="grid-2">
                <x-ui.lw-field name="form.telephone" label="Téléphone" type="tel" autocomplete="off" inputmode="tel" placeholder="+22997000000" hint="Indicatif du Bénin (+229) ajouté si absent." maxlength="20" />
                <x-ui.lw-field name="form.email" label="Adresse e-mail" type="email" autocomplete="off" inputmode="email" hint="Facultative." maxlength="190" />
            </div>
            <div class="grid-2">
                <x-ui.lw-field name="form.pays" label="Pays" autocomplete="off" maxlength="100" />
                <x-ui.lw-field name="form.region" label="Département ou région" autocomplete="off" maxlength="100" />
            </div>
            <x-ui.lw-field name="form.ville" label="Ville" autocomplete="off" maxlength="100" />
            <x-ui.lw-field name="form.adresse" label="Adresse" autocomplete="off" hint="Facultative. Rappel de minimisation : n'enregistrez l'adresse que si elle est nécessaire. Chiffrée." maxlength="255" />
            @if ($mineur)
                <fieldset class="bp-fieldset">
                    <legend class="bp-label">Représentant légal ou autorité compétente <span class="bp-req">(obligatoire pour une personne mineure)</span></legend>
                    <div class="grid-2">
                        <x-ui.lw-field name="form.repNom" label="Nom du représentant" autocomplete="off" required maxlength="120" />
                        <x-ui.lw-field name="form.repLien" label="Lien avec la personne" autocomplete="off" required maxlength="80" placeholder="Parent, tuteur, autorité…" />
                    </div>
                    <x-ui.lw-field name="form.repTelephone" label="Téléphone du représentant" type="tel" autocomplete="off" inputmode="tel" maxlength="20" />
                </fieldset>
                <fieldset class="bp-fieldset">
                    <legend class="bp-label">Contexte de protection <span class="bp-hint">(facultatif, chiffré)</span></legend>
                    <x-ui.lw-field name="form.ctxScolarisation" label="Scolarisation" autocomplete="off" maxlength="150" hint="Niveau ou situation, sans nom d'établissement." />
                    <x-ui.lw-field name="form.ctxFamille" label="Situation familiale" autocomplete="off" maxlength="255" />
                    <x-ui.lw-field name="form.ctxAdulte" label="Adulte de confiance" autocomplete="off" maxlength="255" hint="Lien seulement (tante, enseignant…), sans nom ni numéro." />
                </fieldset>
            @endif
            @if ($doublons['visibles']->isNotEmpty() || $doublons['masques'] > 0)
                @include('livewire.victimes.partiels.doublon', ['doublons' => $doublons, 'zone' => $zone])
            @endif
        @elseif ($step === 3)
            @include('livewire.victimes.partiels.doublon', ['doublons' => $doublons, 'zone' => $zone])
            @if ($texte === null)
                <div class="bp-alert bp-alert-danger" role="alert">Aucun texte de consentement n'est actif. Contactez un administrateur : l'enregistrement est impossible.</div>
            @else
                <h3 class="mb-2">Texte de consentement (version {{ $texte->version }})</h3>
                <blockquote class="consent-texte">{{ $texte->contenu }}</blockquote>
            @endif
            <div class="bp-field">
                <label class="bp-check">
                    <input type="checkbox" wire:model="consent" @error('consent') aria-invalid="true" aria-describedby="f-consent-err" @enderror>
                    <span>{{ $mineur ? 'Le représentant légal (ou l\'autorité compétente) a donné son consentement explicite au traitement des informations de cette personne.' : 'La personne a donné son consentement explicite au traitement de ses informations.' }} <span class="bp-req">(obligatoire)</span></span>
                </label>
                @error('consent') <p class="bp-error" id="f-consent-err">{{ $message }}</p> @enderror
            </div>
            <div class="bp-field">
                <label class="bp-label" for="f-moyen">Moyen de recueil du consentement <span class="bp-req">(obligatoire)</span></label>
                <select class="bp-input" id="f-moyen" wire:model="moyen" @error('moyen') aria-invalid="true" @enderror>
                    <option value="">Choisir…</option>
                    @foreach ($moyens as $m) <option value="{{ $m->value }}">{{ $m->libelle() }}</option> @endforeach
                </select>
                @error('moyen') <p class="bp-error">{{ $message }}</p> @enderror
            </div>
            <div class="bp-field">
                <label class="bp-check"><input type="checkbox" wire:model="partage"><span>La personne accepte le partage de sa fiche avec un autre pair ou un administrateur (facultatif).</span></label>
            </div>
            @if (! $mineur)
                <div class="bp-field">
                    <label class="bp-check"><input type="checkbox" wire:model.live="sensibles"><span>La personne accepte de fournir, de façon facultative, son orientation sexuelle et son identité de genre (statistiques, chiffrées).</span></label>
                </div>
                @if ($sensibles)
                    <div class="grid-2">
                        <x-ui.lw-field name="form.orientation" label="Orientation sexuelle" autocomplete="off" maxlength="100" hint="Facultative." />
                        <x-ui.lw-field name="form.identite" label="Identité de genre" autocomplete="off" maxlength="100" hint="Facultative." />
                    </div>
                @endif
            @endif
            @if ($pairs->isNotEmpty())
                <div class="bp-field">
                    <label class="bp-label" for="f-referent">Pair référent <span class="bp-req">(obligatoire)</span></label>
                    <select class="bp-input" id="f-referent" wire:model="referent" @error('referent') aria-invalid="true" @enderror>
                        <option value="">Choisir un pair actif</option>
                        @foreach ($pairs as $p) <option value="{{ $p->ulid }}">{{ $p->nomComplet() }}@if ($p->ville) ({{ $p->ville }})@endif</option> @endforeach
                    </select>
                    @error('referent') <p class="bp-error">{{ $message }}</p> @enderror
                </div>
            @endif
        @elseif ($step === 4)
            <p class="bp-hint">Facultatif. JPEG, PNG, WebP ou PDF, 5 Mo au maximum par fichier. Les fichiers sont stockés de façon privée et ré-encodés.</p>
            @if ($photosAutorisees)
                <div class="bp-field">
                    <label class="bp-label" for="f-photo">Photo (facultative)</label>
                    <input class="bp-input" id="f-photo" type="file" accept="image/jpeg,image/png,image/webp" wire:model="photo" @error('photo') aria-invalid="true" aria-describedby="f-photo-err" @enderror>
                    @error('photo') <p class="bp-error" id="f-photo-err">{{ $message }}</p> @enderror
                    @if ($photo) <p class="bp-hint">Photo choisie. <button type="button" class="bp-link" wire:click="retirerPhoto">Retirer</button></p> @endif
                </div>
            @else
                <p class="bp-hint">Les photos sont désactivées{{ $mineur ? ' pour une personne mineure' : ' dans les paramètres' }}.</p>
            @endif
            <div class="bp-field">
                <label class="bp-label" for="f-docs">Documents (facultatifs, 5 au maximum)</label>
                <input class="bp-input" id="f-docs" type="file" multiple accept="image/jpeg,image/png,image/webp,application/pdf" wire:model="documents" @error('documents.*') aria-invalid="true" aria-describedby="f-docs-err" @enderror>
                @error('documents') <p class="bp-error">{{ $message }}</p> @enderror
                @error('documents.*') <p class="bp-error" id="f-docs-err">{{ $message }}</p> @enderror
                @if (count($documents) > 0) <p class="bp-hint">{{ count($documents) }} document(s) choisi(s).</p> @endif
            </div>
            <div wire:loading wire:target="photo,documents" class="bp-hint" role="status">Téléversement en cours…</div>
        @else
            <p class="bp-hint">Relisez avant d'enregistrer. Les données sensibles ne sont affichées qu'ici, à vous.</p>
            <dl class="recap">
                <div><dt>Personne</dt><dd>{{ $form->prenom }} {{ $form->nom }} ({{ \App\Domain\Enums\Genre::tryFrom($form->genre)?->libelle() }})</dd></div>
                <div><dt>Âge</dt><dd>{{ $tranche->libelle() }}@if ($form->dateNaissance !== '') (née le {{ \Illuminate\Support\Carbon::parse($form->dateNaissance)->translatedFormat('j F Y') }})@endif</dd></div>
                <div><dt>Contact</dt><dd>{{ $form->telephone ?: 'Pas de téléphone' }} · {{ $form->email ?: 'Pas d\'e-mail' }}</dd></div>
                <div><dt>Lieu</dt><dd>{{ collect([$form->ville, $form->region, $form->pays])->filter()->implode(', ') ?: '—' }}</dd></div>
                <div><dt>Consentement</dt><dd>Recueilli ({{ \App\Domain\Enums\MoyenRecueil::tryFrom($moyen)?->libelle() }}), texte version {{ $texte?->version }}</dd></div>
                <div><dt>Pièces</dt><dd>{{ ($photo ? 1 : 0) + count($documents) }} fichier(s)</dd></div>
            </dl>
        @endif

        <div class="form-actions">
            @if ($step === 1)
                <a class="bp-btn bp-btn-secondary" href="{{ $retour }}" wire:navigate>Annuler</a>
            @else
                <button type="button" class="bp-btn bp-btn-secondary" wire:click="precedent">Retour</button>
            @endif
            <button type="submit" class="bp-btn bp-btn-primary" wire:loading.attr="disabled" wire:target="suivant,enregistrer,photo,documents">{{ $step < $maxEtape ? 'Continuer' : ($edition ? 'Enregistrer' : 'Enregistrer la personne') }}</button>
        </div>
    </form>
</div>
