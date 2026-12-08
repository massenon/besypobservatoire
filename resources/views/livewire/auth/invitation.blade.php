<div>
    @if (! $valide)
        <h1 class="mb-2">Ce lien n'est plus valable</h1>
        <p class="mb-4">Ce lien est expiré ou a déjà été utilisé. Demandez à un administrateur de BESYP de vous envoyer une nouvelle invitation.</p>
        <p><a class="bp-btn bp-btn-secondary" href="{{ route('login') }}">Aller à la connexion</a></p>
    @else
        <h1 class="mb-2">Activer mon compte{{ $prenom !== '' ? ', '.$prenom : '' }}</h1>
        <p class="bp-hint mb-4">Choisissez votre mot de passe et acceptez la charte de confidentialité. Ce lien ne peut servir qu'une fois.</p>

        @error('general') <div class="bp-alert bp-alert-danger" role="alert">{{ $message }}</div> @enderror

        <form wire:submit="activer" novalidate>
            <x-ui.lw-password name="motDePasse" label="Mot de passe" :strength="true" hint="12 caractères minimum. Évitez votre nom et votre adresse e-mail." />
            <x-ui.lw-password name="motDePasseConfirmation" label="Confirmation du mot de passe" />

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
                            <input type="checkbox" wire:model="{{ $champ }}" id="f-{{ $champ }}" @if ($errors->has($champ)) aria-invalid="true" aria-describedby="f-{{ $champ }}-err" @endif>
                            <span>{{ $texte }}</span>
                        </label>
                        @error($champ) <p class="bp-error" id="f-{{ $champ }}-err">{{ $message }}</p> @enderror
                    </div>
                @endforeach
            </fieldset>

            <div class="bp-actions">
                <button type="submit" class="bp-btn bp-btn-primary bp-btn-block" wire:loading.attr="disabled">Activer mon compte</button>
            </div>
        </form>
    @endif
</div>
