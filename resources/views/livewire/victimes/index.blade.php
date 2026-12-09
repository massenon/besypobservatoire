<div>
    <x-ui.page-header :titre="$zone === 'admin' ? 'Victimes' : 'Mes victimes'" sousTitre="Personnes accompagnées. Les noms ne sont jamais utilisés comme identifiant : chaque fiche porte un code anonyme.">
        <x-slot:actions>
            @if ($peutExporter)
                <x-ui.confirm-btn :config="$configExport" class="bp-btn-secondary" data-testid="exporter-liste"><x-ui.icon name="download" /> Exporter</x-ui.confirm-btn>
            @endif
            @if ($peutCreer)
                <a class="bp-btn bp-btn-primary" href="{{ route($zone.'.victimes.creer') }}" wire:navigate>Enregistrer une victime</a>
            @endif
        </x-slot:actions>
    </x-ui.page-header>

    <section aria-labelledby="vic-kpi">
        <h2 id="vic-kpi" class="sr-only">Indicateurs clés</h2>
        <div class="kpi-grid mb-6">
            <div class="kpi"><span class="kpi-title">Personnes accompagnées</span><span class="kpi-value">{{ $total }}</span></div>
            <div class="kpi"><span class="kpi-title">Consentement actif</span><span class="kpi-value">{{ $avecConsentement }}</span></div>
            <div class="kpi"><span class="kpi-title">Sans consentement actif</span><span class="kpi-value">{{ $sansConsentement }}</span></div>
            @if ($estAdmin)
                <div class="kpi"><span class="kpi-title">Dans la corbeille</span><span class="kpi-value">{{ $corbeille }}</span></div>
            @endif
        </div>
    </section>

    <section aria-labelledby="vic-liste">
        <h2 id="vic-liste" class="sr-only">Liste des victimes</h2>

        @if ($estAdmin)
            <div class="tabs" role="group" aria-label="Affichage">
                <button type="button" class="tab-btn" wire:click="choisirVue('actives')" aria-pressed="{{ $vue === 'actives' ? 'true' : 'false' }}">Fiches actives</button>
                <button type="button" class="tab-btn" wire:click="choisirVue('corbeille')" aria-pressed="{{ $vue === 'corbeille' ? 'true' : 'false' }}">Corbeille ({{ $corbeille }})</button>
            </div>
        @endif

        <div class="toolbar" role="search">
            <div class="bp-field">
                <label class="bp-label" for="vic-recherche">Rechercher</label>
                <input class="bp-input" id="vic-recherche" type="search" wire:model.live.debounce.300ms="recherche" placeholder="Code, ville ou « Prénom Nom » complet" autocomplete="off" maxlength="100" aria-describedby="vic-recherche-aide">
                <p class="bp-hint" id="vic-recherche-aide">Le nom doit être saisi en entier : il est chiffré en base.</p>
            </div>
            @if ($estAdmin)
                <div class="bp-field">
                    <label class="bp-label" for="vic-pair">Pair référent</label>
                    <select class="bp-input" id="vic-pair" wire:model.live="referent">
                        <option value="">Tous les pairs</option>
                        @foreach ($pairs as $p) <option value="{{ $p->ulid }}">{{ $p->nomComplet() }}</option> @endforeach
                    </select>
                </div>
            @endif
            <div class="bp-field">
                <label class="bp-label" for="vic-consentement">Consentement</label>
                <select class="bp-input" id="vic-consentement" wire:model.live="consentement">
                    <option value="">Indifférent</option>
                    <option value="oui">Actif</option>
                    <option value="non">Retiré ou absent</option>
                </select>
            </div>
            @if ($filtresActifs)
                <div class="bp-field toolbar-reset"><button type="button" class="bp-btn bp-btn-ghost bp-btn-sm" wire:click="reinitialiser">Réinitialiser</button></div>
            @endif
        </div>

        <p role="status" class="bp-hint">{{ $victimes->total() }} résultat{{ $victimes->total() > 1 ? 's' : '' }}<span wire:loading.delay.short> · chargement…</span></p>

        @if ($victimes->isEmpty())
            <div class="bp-card bp-card-app" role="status">
                @if ($filtresActifs)
                    <h2>Aucun résultat</h2>
                    <p class="bp-hint">Modifiez ou réinitialisez vos filtres.</p>
                    <button type="button" class="bp-btn bp-btn-secondary bp-btn-sm mt-4" wire:click="reinitialiser">Réinitialiser</button>
                @elseif ($vue === 'corbeille')
                    <h2>La corbeille est vide</h2>
                @else
                    <h2>Aucune victime enregistrée</h2>
                    @if ($peutCreer)
                        <p class="bp-hint">Enregistrez la première personne accompagnée.</p>
                        <a class="bp-btn bp-btn-primary bp-btn-sm mt-4" href="{{ route($zone.'.victimes.creer') }}" wire:navigate>Enregistrer une victime</a>
                    @endif
                @endif
            </div>
        @else
            <div class="table-wrap">
                <table class="bp-table bp-table-stack">
                    <caption class="sr-only">Personnes accompagnées</caption>
                    <thead>
                        <tr>
                            <x-ui.en-tete-tri colonne="code" libelle="Code" :tri="$tri" :sens="$sens" />
                            <th scope="col">Personne</th>
                            <th scope="col" class="col-secondaire">Genre</th>
                            <x-ui.en-tete-tri colonne="ville" libelle="Ville" :tri="$tri" :sens="$sens" class="col-secondaire" />
                            @if ($estAdmin) <th scope="col" class="col-secondaire">Pair référent</th> @endif
                            <x-ui.en-tete-tri colonne="cas_count" libelle="Cas" :tri="$tri" :sens="$sens" />
                            <x-ui.en-tete-tri colonne="dernier_suivi_le" libelle="Dernier suivi" :tri="$tri" :sens="$sens" class="col-secondaire" />
                            <th scope="col">Dossier</th>
                            <th scope="col"><span class="sr-only">Actions</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($victimes as $v)
                            <tr wire:key="v-{{ $v->ulid }}">
                                <td data-label="Code"><a class="pair-nom" href="{{ route($zone.'.victimes.show', $v->ulid) }}" wire:navigate>{{ $v->code }}</a></td>
                                <td data-label="Personne">{{ $v->estMineur() ? $v->initiales() : $v->nomComplet() }}@if ($v->estMineur()) <span class="bp-badge bp-badge-en_cours">Mineur(e)</span>@endif</td>
                                <td data-label="Genre" class="col-secondaire">{{ $v->genre->libelle() }}</td>
                                <td data-label="Ville" class="col-secondaire">{{ $v->ville ?? '—' }}</td>
                                @if ($estAdmin) <td data-label="Pair référent" class="col-secondaire">{{ $v->pairReferent->nomComplet() }}</td> @endif
                                <td data-label="Cas">{{ $v->cas_count }}</td>
                                <td data-label="Dernier suivi" class="col-secondaire">@if ($v->dernier_suivi_le) <time datetime="{{ \Illuminate\Support\Carbon::parse($v->dernier_suivi_le)->toIso8601String() }}">{{ \Illuminate\Support\Carbon::parse($v->dernier_suivi_le)->translatedFormat('j M Y') }}</time> @else — @endif</td>
                                <td data-label="Dossier">
                                    @if ($v->trashed())
                                        <span class="bp-badge bp-badge-compte-archive"><span aria-hidden="true">▢</span>Supprimée</span>
                                    @elseif ($v->consentement_actif)
                                        <span class="bp-badge bp-badge-clos"><span aria-hidden="true">✓</span>Consentement actif</span>
                                    @else
                                        <span class="bp-badge bp-badge-compte-suspendu"><span aria-hidden="true">!</span>Sans consentement</span>
                                    @endif
                                </td>
                                <td data-label="Actions">
                                    @if ($v->trashed())
                                        <x-ui.confirm-btn class="bp-btn bp-btn-secondary bp-btn-sm" :config="\App\Support\Confirmation::fenetre('Restaurer la fiche '.$v->code.' ?', 'La fiche et ses cas supprimés avec elle redeviennent visibles de son pair référent.', 'Restaurer', 'restaurer', [$v->ulid])">Restaurer<span class="sr-only"> la fiche {{ $v->code }}</span></x-ui.confirm-btn>
                                    @else
                                        <a class="bp-btn bp-btn-secondary bp-btn-sm" href="{{ route($zone.'.victimes.show', $v->ulid) }}" wire:navigate>Ouvrir<span class="sr-only"> la fiche {{ $v->code }}</span></a>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <x-ui.pagination :pager="$victimes" />
        @endif
    </section>
</div>
