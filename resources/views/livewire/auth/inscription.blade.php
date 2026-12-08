<div>
    @php
        $etapes = [1 => 'Identité', 2 => 'Compte et sécurité', 3 => 'Engagement'];
    @endphp
    <h1 class="mb-2">Rejoindre les pairs éducateurs</h1>
    <p class="bp-hint mb-4">Votre demande sera examinée par un administrateur avant tout accès. Aucune donnée de victime n'est demandée ici.</p>

    <ol class="steps" aria-label="Progression de l'inscription">
        @foreach ($etapes as $numero => $libelle)
            <li @if ($step === $numero) aria-current="step" @endif @class(['steps-item', 'is-done' => $step > $numero, 'is-current' => $step === $numero])>
                <span class="steps-num" aria-hidden="true">{{ $numero }}</span>
                <span class="steps-label"><span class="sr-only">Étape {{ $numero }} sur 3 : </span>{{ $libelle }}</span>
            </li>
        @endforeach
    </ol>
    <p class="sr-only" role="status" aria-live="polite">Étape {{ $step }} sur 3 : {{ $etapes[$step] }}</p>

    @error('general')
        <div class="bp-alert bp-alert-danger" role="alert">{{ $message }}</div>
    @enderror

    @if ($step === 1)
        <form wire:submit="suivant" novalidate wire:key="etape-1">
            <h2 id="titre-etape" tabindex="-1" class="mb-4">Étape 1 : votre identité</h2>
            <div class="grid-2">
                <x-ui.lw-field name="prenom" label="Prénom" autocomplete="given-name" :required="true" />
                <x-ui.lw-field name="nom" label="Nom" autocomplete="family-name" :required="true" />
            </div>
            <div class="bp-field">
                <label class="bp-label" for="f-genre">Genre</label>
                <select class="bp-input" id="f-genre" wire:model="genre" @if ($errors->has('genre')) aria-invalid="true" @endif>
                    @foreach ($genres as $g)
                        <option value="{{ $g->value }}">{{ $g->libelle() }}</option>
                    @endforeach
                </select>
                <p class="bp-hint">Facultatif.</p>
            </div>
            <div class="grid-2">
                <x-ui.lw-field name="ville" label="Ville" autocomplete="address-level2" :required="true" />
                <x-ui.lw-field name="pays" label="Pays" autocomplete="country-name" :required="true" />
            </div>
            <div class="bp-actions">
                <button type="submit" class="bp-btn bp-btn-primary bp-btn-block" wire:loading.attr="disabled">Continuer</button>
            </div>
        </form>
    @elseif ($step === 2)
        <form wire:submit="suivant" novalidate wire:key="etape-2">
            <h2 id="titre-etape" tabindex="-1" class="mb-4">Étape 2 : votre compte</h2>
            <x-ui.lw-field name="email" label="Adresse e-mail" type="email" autocomplete="email" inputmode="email" :required="true" hint="Un lien de confirmation y sera envoyé." />
            <x-ui.lw-field name="telephone" label="Téléphone" type="tel" autocomplete="tel" inputmode="tel" placeholder="+229 01 23 45 67 89" hint="Facultatif, au format international (commence par +)." />
            <x-ui.lw-password name="motDePasse" label="Mot de passe" :strength="true" hint="12 caractères minimum. Évitez votre nom et votre adresse e-mail." />
            <x-ui.lw-password name="motDePasseConfirmation" label="Confirmation du mot de passe" />
            <div class="bp-actions bp-actions-split">
                <button type="button" class="bp-btn bp-btn-secondary" wire:click="precedent">Retour</button>
                <button type="submit" class="bp-btn bp-btn-primary" wire:loading.attr="disabled">Continuer</button>
            </div>
        </form>
    @else
        <form wire:submit="envoyer" novalidate wire:key="etape-3">
            <h2 id="titre-etape" tabindex="-1" class="mb-4">Étape 3 : engagement et envoi</h2>

            <dl class="recap" aria-label="Récapitulatif de votre demande">
                <div><dt>Nom</dt><dd>{{ $prenom }} {{ $nom }}</dd></div>
                <div><dt>Lieu</dt><dd>{{ $ville }}, {{ $pays }}</dd></div>
                <div><dt>E-mail</dt><dd>{{ $email }}</dd></div>
                @if ($telephone !== '') <div><dt>Téléphone</dt><dd>{{ $telephone }}</dd></div> @endif
            </dl>

            <fieldset class="bp-fieldset">
                <legend class="bp-label">Charte de confidentialité du pair éducateur</legend>
                <p class="bp-hint mb-2">Les personnes accompagnées nous confient des informations très sensibles. Cochez chaque engagement pour continuer.</p>
                @foreach ([
                    'accepteConfidentialite' => 'Je m\'engage à garder strictement confidentielles les informations sur les personnes accompagnées et à ne les partager avec personne en dehors du cadre de ma mission.',
                    'accepteUsageDonnees' => 'Je m\'engage à n\'utiliser ces données que pour l\'accompagnement, et à ne jamais les copier ou les conserver hors de l\'application.',
                    'accepteConditions' => 'J\'accepte les conditions d\'utilisation de l\'application.',
                ] as $champ => $texte)
                    <div class="bp-check-block">
                        <label class="bp-check">
                            <input type="checkbox" wire:model="{{ $champ }}" id="f-{{ $champ }}"
                                   @if ($errors->has($champ)) aria-invalid="true" aria-describedby="f-{{ $champ }}-err" @endif>
                            <span>{{ $texte }}</span>
                        </label>
                        @error($champ) <p class="bp-error" id="f-{{ $champ }}-err">{{ $message }}</p> @enderror
                    </div>
                @endforeach
            </fieldset>

            <div class="hp" aria-hidden="true">
                <label>Ne pas remplir ce champ <input type="text" wire:model="siteWeb" tabindex="-1" autocomplete="off"></label>
            </div>

            <p class="bp-hint mb-4">Après l'envoi, vous confirmez votre adresse e-mail, puis un administrateur examine votre demande (réponse annoncée sous {{ config('besypo.inscription.delai_reponse_annonce') }}).</p>
            <div class="bp-actions bp-actions-split">
                <button type="button" class="bp-btn bp-btn-secondary" wire:click="precedent">Retour</button>
                <button type="submit" class="bp-btn bp-btn-primary" wire:loading.attr="disabled">Envoyer ma demande</button>
            </div>
        </form>
    @endif

    <p class="mt-6 text-center">Vous avez déjà un compte ? <a href="{{ route('login') }}">Se connecter</a></p>
</div>
