<div>
    @php
        $libelles = ['victime' => 'Personne', 'faits' => 'Faits', 'services' => 'Services', 'recit' => 'Récit', 'recap' => 'Récapitulatif'];
    @endphp
    <x-ui.page-header :titre="$edition ? 'Modifier le cas' : 'Déclarer un cas'"
        :sousTitre="$edition ? 'Corrigez les faits. Le journal ne conserve que les noms des champs modifiés.' : 'Quelques étapes courtes. N\'écrivez que ce qui est utile à l\'accompagnement : pas de nom complet dans le récit.'" />

    <ol class="steps" aria-label="Progression">
        @foreach ($etapes as $i => $cle)
            @php($numero = $i + 1)
            <li @if ($step === $numero) aria-current="step" @endif @class(['steps-item', 'is-done' => $step > $numero, 'is-current' => $step === $numero])>
                <span class="steps-num" aria-hidden="true">{{ $numero }}</span>
                <span class="steps-label"><span class="sr-only">Étape {{ $numero }} sur {{ $maxEtape }} : </span>{{ $libelles[$cle] }}</span>
            </li>
        @endforeach
    </ol>
    <p class="sr-only" role="status" aria-live="polite">Étape {{ $step }} sur {{ $maxEtape }} : {{ $libelles[$etape] }}</p>

    @error('general') <div class="bp-alert bp-alert-danger" role="alert">{{ $message }}</div> @enderror

    <form wire:submit="{{ $step < $maxEtape ? 'suivant' : 'enregistrer' }}" novalidate class="bp-card bp-card-app form-page" wire:key="etape-{{ $etape }}" id="cas-form" data-brouillon>
        <h2 id="titre-etape" tabindex="-1" class="mb-4">Étape {{ $step }} : {{ $libelles[$etape] }}</h2>

        @if ($etape === 'victime')
            <div class="tabs" role="group" aria-label="Personne concernée">
                <button type="button" class="tab-btn" wire:click="choisirMode('existante')" aria-pressed="{{ $mode === 'existante' ? 'true' : 'false' }}">Personne déjà accompagnée</button>
                <button type="button" class="tab-btn" wire:click="choisirMode('nouvelle')" aria-pressed="{{ $mode === 'nouvelle' ? 'true' : 'false' }}">Nouvelle personne</button>
            </div>

            @if ($mode === 'existante')
                <div class="bp-field">
                    <label class="bp-label" for="cas-rech-victime">Rechercher une personne</label>
                    <input class="bp-input" id="cas-rech-victime" type="search" wire:model.live.debounce.300ms="rechercheVictime" placeholder="Code, ville ou « Prénom Nom » complet" autocomplete="off" maxlength="100" aria-describedby="cas-rech-victime-aide">
                    <p class="bp-hint" id="cas-rech-victime-aide">Les personnes sans consentement actif sont signalées : un cas ne peut leur être ajouté qu'avec une justification.</p>
                </div>
                <fieldset class="bp-fieldset">
                    <legend class="bp-label">Personne concernée <span class="bp-req">(obligatoire)</span></legend>
                    @if ($selection)
                        <label class="bp-check" wire:key="v-{{ $selection->ulid }}">
                            <input type="radio" name="victimeUlid" value="{{ $selection->ulid }}" wire:model.live="victimeUlid">
                            <span><strong>{{ $selection->code }}</strong> · {{ $selection->estMineur() ? $selection->initiales().' (mineur(e))' : $selection->nomComplet() }}@if ($selection->ville), {{ $selection->ville }}@endif @unless ($selection->consentement_actif) <span class="bp-badge bp-badge-cas-sans-consentement"><span aria-hidden="true">◇</span>Sans consentement actif</span> @endunless</span>
                        </label>
                    @endif
                    @forelse ($resultats as $r)
                        <label class="bp-check" wire:key="v-{{ $r->ulid }}">
                            <input type="radio" name="victimeUlid" value="{{ $r->ulid }}" wire:model.live="victimeUlid">
                            <span><strong>{{ $r->code }}</strong> · {{ $r->estMineur() ? $r->initiales().' (mineur(e))' : $r->nomComplet() }}@if ($r->ville), {{ $r->ville }}@endif @unless ($r->consentement_actif) <span class="bp-badge bp-badge-cas-sans-consentement"><span aria-hidden="true">◇</span>Sans consentement actif</span> @endunless</span>
                        </label>
                    @empty
                        @unless ($selection)
                            <p class="bp-hint" role="status">Aucune personne trouvée. Modifiez la recherche ou enregistrez une nouvelle personne.</p>
                        @endunless
                    @endforelse
                    @error('victimeUlid') <p class="bp-error">{{ $message }}</p> @enderror
                </fieldset>
                @if ($sansConsentement)
                    <fieldset class="bp-fieldset">
                        <legend class="bp-label">Justification : pas de consentement actif <span class="bp-req">(obligatoire)</span></legend>
                        <p class="bp-hint">Recueillez de préférence le consentement sur la fiche de la personne. En cas d'urgence ou de danger, vous pouvez déclarer le cas avec une justification : elle est conservée, signalée aux administrateurs et journalisée. N'indiquez aucun nom ni détail personnel.</p>
                        <div class="bp-field">
                            <label class="bp-label" for="f-derog-motif">Motif</label>
                            <select class="bp-input" id="f-derog-motif" wire:model="derogMotif" @error('derogMotif') aria-invalid="true" aria-describedby="f-derog-motif-err" @enderror>
                                <option value="">Choisir un motif</option>
                                @foreach ($motifsSansConsentement as $m) <option value="{{ $m->id }}">{{ $m->libelle }}</option> @endforeach
                            </select>
                            @error('derogMotif') <p class="bp-error" id="f-derog-motif-err">{{ $message }}</p> @enderror
                        </div>
                        <div class="bp-field">
                            <label class="bp-label" for="f-derog-com">Commentaire (au moins {{ \App\Actions\Cas\JustifierSansConsentement::COMMENTAIRE_MIN }} caractères)</label>
                            <textarea class="bp-input" id="f-derog-com" rows="3" wire:model="derogCommentaire" maxlength="{{ \App\Actions\Cas\JustifierSansConsentement::COMMENTAIRE_MAX }}" @error('derogCommentaire') aria-invalid="true" aria-describedby="f-derog-com-err" @enderror></textarea>
                            @error('derogCommentaire') <p class="bp-error" id="f-derog-com-err">{{ $message }}</p> @enderror
                        </div>
                    </fieldset>
                @endif
            @else
                <p class="bp-hint">Le consentement de la personne est obligatoire. Les autres informations (adresse, e-mail, pièces) se complètent ensuite sur sa fiche.</p>
                <div class="grid-2">
                    <x-ui.lw-field name="victime.prenom" label="Prénom" autocomplete="off" required maxlength="100" />
                    <x-ui.lw-field name="victime.nom" label="Nom" autocomplete="off" required maxlength="100" />
                </div>
                <div class="grid-2">
                    <div class="bp-field">
                        <label class="bp-label" for="f-victime.genre">Genre <span class="bp-req">(obligatoire)</span></label>
                        <select class="bp-input" id="f-victime.genre" wire:model="victime.genre">
                            @foreach ($genres as $g) <option value="{{ $g->value }}">{{ $g->libelle() }}</option> @endforeach
                        </select>
                    </div>
                    <div class="bp-field">
                        <label class="bp-label" for="f-victime.trancheAge">Tranche d'âge (si la date est inconnue)</label>
                        <select class="bp-input" id="f-victime.trancheAge" wire:model.live="victime.trancheAge" @disabled($victime->dateNaissance !== '')>
                            @foreach ($tranches as $t) <option value="{{ $t->value }}">{{ $t->libelle() }}</option> @endforeach
                        </select>
                    </div>
                </div>
                <div class="grid-2">
                    <x-ui.lw-field name="victime.dateNaissance" label="Date de naissance" type="date" hint="Facultative. Chiffrée. Sert à calculer la tranche d'âge." :live="true" />
                    <x-ui.lw-field name="victime.telephone" label="Téléphone" type="tel" autocomplete="off" inputmode="tel" placeholder="+22997000000" hint="Facultatif. Indicatif +229 ajouté si absent." maxlength="20" />
                </div>
                <x-ui.lw-field name="victime.ville" label="Ville" autocomplete="off" maxlength="100" />
                @if ($mineurNouveau)
                    <div class="bp-alert bp-alert-info" role="status">Personne mineure : le consentement est celui du représentant légal. Aucune photo, aucune donnée d'orientation ni d'identité de genre.@if (! $peutMineurs) <strong> Votre formation « mineurs » n'est pas attestée : vous ne pourrez pas enregistrer ce cas.</strong>@endif</div>
                    <fieldset class="bp-fieldset">
                        <legend class="bp-label">Représentant légal ou autorité compétente <span class="bp-req">(obligatoire)</span></legend>
                        <div class="grid-2">
                            <x-ui.lw-field name="victime.repNom" label="Nom du représentant" autocomplete="off" required maxlength="120" />
                            <x-ui.lw-field name="victime.repLien" label="Lien avec la personne" autocomplete="off" required maxlength="80" placeholder="Parent, tuteur, autorité…" />
                        </div>
                    </fieldset>
                @endif
                @if ($texte === null)
                    <div class="bp-alert bp-alert-danger" role="alert">Aucun texte de consentement n'est actif. Contactez un administrateur : l'enregistrement est impossible.</div>
                @else
                    <details class="mb-4"><summary>Texte de consentement (version {{ $texte->version }})</summary><blockquote class="consent-texte">{{ $texte->contenu }}</blockquote></details>
                @endif
                <div class="bp-field">
                    <label class="bp-check">
                        <input type="checkbox" wire:model="consent" @error('consent') aria-invalid="true" aria-describedby="f-consent-err" @enderror>
                        <span>{{ $mineurNouveau ? 'Le représentant légal (ou l\'autorité compétente) a donné son consentement explicite.' : 'La personne a donné son consentement explicite au traitement de ses informations.' }} <span class="bp-req">(obligatoire)</span></span>
                    </label>
                    @error('consent') <p class="bp-error" id="f-consent-err">{{ $message }}</p> @enderror
                </div>
                <div class="grid-2">
                    <div class="bp-field">
                        <label class="bp-label" for="f-moyen">Moyen de recueil du consentement <span class="bp-req">(obligatoire)</span></label>
                        <select class="bp-input" id="f-moyen" wire:model="moyen" @error('moyen') aria-invalid="true" @enderror>
                            <option value="">Choisir…</option>
                            @foreach ($moyens as $m) <option value="{{ $m->value }}">{{ $m->libelle() }}</option> @endforeach
                        </select>
                        @error('moyen') <p class="bp-error">{{ $message }}</p> @enderror
                    </div>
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
                </div>
                <label class="bp-check"><input type="checkbox" wire:model="partage"><span>La personne accepte le partage de sa fiche avec un autre pair ou un administrateur (facultatif).</span></label>
            @endif
        @elseif ($etape === 'faits')
            @unless ($edition)
                <div class="bp-alert bp-alert-info" data-brouillon-banniere hidden role="status">
                    Un brouillon des listes choisies (catégorie, violence, services) existe sur cet appareil. Il ne contient ni récit ni donnée de la personne.
                    <button type="button" class="bp-btn bp-btn-secondary bp-btn-sm" data-brouillon-reprendre>Reprendre</button>
                    <button type="button" class="bp-btn bp-btn-ghost bp-btn-sm" data-brouillon-ignorer>Ignorer</button>
                </div>
            @endunless
            <div class="grid-2">
                <x-ui.lw-field name="form.dateFaits" label="Date des faits" type="date" required max="{{ now()->format('Y-m-d') }}" />
                <x-ui.lw-field name="form.heureFaits" label="Heure (facultative)" type="time" />
            </div>
            <x-ui.lw-field name="form.lieu" label="Lieu (facultatif)" autocomplete="off" maxlength="150" hint="Une ville ou un quartier suffit : pas d'adresse précise." />
            <div class="grid-2">
                <div class="bp-field">
                    <label class="bp-label" for="f-form.categorieId">Catégorie <span class="bp-req">(obligatoire)</span></label>
                    <select class="bp-input" id="f-form.categorieId" wire:model="form.categorieId" data-brouillon-champ="categorieId" @error('form.categorieId') aria-invalid="true" aria-describedby="f-form.categorieId-err" @enderror>
                        <option value="">Choisir…</option>
                        @foreach ($categories as $c) <option value="{{ $c->id }}">{{ $c->libelle }}</option> @endforeach
                    </select>
                    @error('form.categorieId') <p class="bp-error" id="f-form.categorieId-err">{{ $message }}</p> @enderror
                </div>
                <div class="bp-field">
                    <label class="bp-label" for="f-form.typeViolenceId">Type de violence <span class="bp-req">(obligatoire)</span></label>
                    <select class="bp-input" id="f-form.typeViolenceId" wire:model="form.typeViolenceId" data-brouillon-champ="typeViolenceId" @error('form.typeViolenceId') aria-invalid="true" aria-describedby="f-form.typeViolenceId-err" @enderror>
                        <option value="">Choisir…</option>
                        @foreach ($violences as $v) <option value="{{ $v->id }}">{{ $v->libelle }}</option> @endforeach
                    </select>
                    @error('form.typeViolenceId') <p class="bp-error" id="f-form.typeViolenceId-err">{{ $message }}</p> @enderror
                </div>
            </div>
            <div class="grid-2">
                <div class="bp-field">
                    <label class="bp-label" for="f-form.priorite">Priorité</label>
                    <select class="bp-input" id="f-form.priorite" wire:model="form.priorite">
                        @foreach ($priorites as $p) <option value="{{ $p->value }}">{{ $p->libelle() }}</option> @endforeach
                    </select>
                </div>
                <div class="bp-field">
                    <span class="bp-label" id="lbl-danger">Sécurité immédiate</span>
                    <label class="bp-check"><input type="checkbox" wire:model="form.dangerImminent" aria-describedby="lbl-danger"><span>La personne est en danger imminent.</span></label>
                </div>
            </div>
        @elseif ($etape === 'services')
            <fieldset class="bp-fieldset">
                <legend class="bp-label">Services rendus <span class="bp-req">(au moins un)</span></legend>
                @foreach ($typesService as $t)
                    <label class="bp-check" wire:key="s-{{ $t->id }}">
                        <input type="checkbox" value="{{ $t->id }}" wire:model="form.services" data-brouillon-champ="services" @error('form.services') aria-invalid="true" @enderror>
                        <span>{{ $t->libelle }}@if ($t->description) <span class="bp-hint"> : {{ $t->description }}</span>@endif</span>
                    </label>
                @endforeach
                @error('form.services') <p class="bp-error">{{ $message }}</p> @enderror
                @error('form.services.*') <p class="bp-error">{{ $message }}</p> @enderror
            </fieldset>
        @elseif ($etape === 'recit')
            <div class="bp-alert bp-alert-info" role="note">Évitez les informations non nécessaires : pas de nom complet, d'adresse précise ni de numéro de téléphone dans le récit. Il est chiffré en base et affiché seulement à la demande.</div>
            <div class="bp-field">
                <label class="bp-label" for="f-form.recit">Récit <span class="bp-req">(obligatoire)</span></label>
                <textarea class="bp-input" id="f-form.recit" rows="8" wire:model.live.debounce.500ms="form.recit" maxlength="{{ \App\Actions\Cas\DeclarerCas::RECIT_MAX }}" aria-describedby="f-recit-compteur @error('form.recit') f-form.recit-err @enderror" @error('form.recit') aria-invalid="true" @enderror required aria-required="true"></textarea>
                <p class="bp-hint" id="f-recit-compteur">{{ mb_strlen($form->recit) }} / {{ \App\Actions\Cas\DeclarerCas::RECIT_MAX }} caractères</p>
                @error('form.recit') <p class="bp-error" id="f-form.recit-err">{{ $message }}</p> @enderror
            </div>
            <div class="bp-field">
                <label class="bp-label" for="f-form.mesuresProtection">Mesures de protection mises en place (facultatif)</label>
                <textarea class="bp-input" id="f-form.mesuresProtection" rows="3" wire:model="form.mesuresProtection" maxlength="1000"></textarea>
                @error('form.mesuresProtection') <p class="bp-error">{{ $message }}</p> @enderror
            </div>
        @else
            <p class="bp-hint">Relisez avant d'enregistrer. Le récit n'est pas affiché ici.</p>
            <dl class="recap">
                <div><dt>Personne</dt><dd>{{ $recapVictime['code'] ?? '—' }}@if ($recapVictime && $recapVictime['identite'] !== '') · {{ $recapVictime['identite'] }}@endif</dd></div>
                <div><dt>Faits</dt><dd>{{ $form->dateFaits !== '' ? \Illuminate\Support\Carbon::parse($form->dateFaits)->translatedFormat('j F Y') : '—' }}@if ($form->heureFaits !== '') à {{ $form->heureFaits }}@endif @if ($form->lieu !== '') · {{ $form->lieu }}@endif</dd></div>
                <div><dt>Catégorie</dt><dd>{{ $categories->firstWhere('id', (int) $form->categorieId)?->libelle ?? '—' }}</dd></div>
                <div><dt>Violence</dt><dd>{{ $violences->firstWhere('id', (int) $form->typeViolenceId)?->libelle ?? '—' }}</dd></div>
                <div><dt>Services</dt><dd>{{ $typesService->whereIn('id', $form->servicesIds())->pluck('libelle')->implode(', ') ?: '—' }}</dd></div>
                <div><dt>Priorité</dt><dd>{{ \App\Domain\Enums\PrioriteCas::tryFrom($form->priorite)?->libelle() }}@if ($form->dangerImminent) · <strong>Danger imminent</strong>@endif</dd></div>
                <div><dt>Récit</dt><dd>{{ mb_strlen($form->recit) }} caractères</dd></div>
            </dl>
            @if ($sansConsentement)
                <div class="bp-alert bp-alert-warning" role="status">Ce cas sera enregistré sans consentement actif, avec votre justification. Les administrateurs en seront informés.</div>
            @endif
            @if ($mode === 'nouvelle')
                <p class="bp-hint">Le consentement de la personne est enregistré avec sa fiche, dans la même opération que le cas : si l'un échoue, rien n'est créé.</p>
            @endif
        @endif

        <div class="form-actions">
            @if ($step === 1)
                <a class="bp-btn bp-btn-secondary" href="{{ $retour }}" wire:navigate>Annuler</a>
            @else
                <button type="button" class="bp-btn bp-btn-secondary" wire:click="precedent">Retour</button>
            @endif
            <button type="submit" class="bp-btn bp-btn-primary" wire:loading.attr="disabled" wire:target="suivant,enregistrer">{{ $step < $maxEtape ? 'Continuer' : ($edition ? 'Enregistrer' : 'Déclarer le cas') }}</button>
        </div>
    </form>
</div>
