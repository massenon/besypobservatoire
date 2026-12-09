@php
    $onglets = ['' => 'Tous', 'ouvert' => 'Ouverts', 'en_cours' => 'En cours', 'transmis' => 'Transmis', 'clos' => 'Clos'];
    if ($estAdmin) { $onglets['corbeille'] = 'Corbeille ('.$corbeille.')'; }
@endphp
<div>
    <x-ui.page-header :titre="$zone === 'admin' ? 'Cas' : 'Mes cas'" sousTitre="Dossiers de violence déclarés. Chaque cas porte un numéro anonyme ; le récit n'est jamais affiché dans la liste.">
        <x-slot:actions>
            @if ($peutCreer)
                <a class="bp-btn bp-btn-primary" href="{{ route($zone.'.cas.creer') }}" wire:navigate>Déclarer un cas</a>
            @endif
        </x-slot:actions>
    </x-ui.page-header>

    <section aria-labelledby="cas-kpi">
        <h2 id="cas-kpi" class="sr-only">Indicateurs clés</h2>
        <div class="kpi-grid mb-6">
            <button type="button" class="kpi kpi-btn" wire:click="choisirOnglet('ouvert')" aria-pressed="{{ $statut === 'ouvert' ? 'true' : 'false' }}"><span class="kpi-title">Cas ouverts</span><span class="kpi-value">{{ $kpi['ouverts'] }}</span></button>
            <button type="button" class="kpi kpi-btn" wire:click="choisirOnglet('en_cours')" aria-pressed="{{ $statut === 'en_cours' ? 'true' : 'false' }}"><span class="kpi-title">Cas en cours</span><span class="kpi-value">{{ $kpi['en_cours'] }}</span></button>
            <button type="button" class="kpi kpi-btn" wire:click="choisirOnglet('transmis')" aria-pressed="{{ $statut === 'transmis' ? 'true' : 'false' }}"><span class="kpi-title">Cas transmis</span><span class="kpi-value">{{ $kpi['transmis'] }}</span></button>
            <button type="button" class="kpi kpi-btn" wire:click="$set('sansSuivi', '30')" aria-pressed="{{ $sansSuivi === '30' ? 'true' : 'false' }}"><span class="kpi-title">Sans suivi depuis 30 jours</span><span class="kpi-value">{{ $kpi['a_relancer'] }}</span></button>
        </div>
    </section>

    <section aria-labelledby="cas-liste">
        <h2 id="cas-liste" class="sr-only">Liste des cas</h2>

        <div class="tabs" role="group" aria-label="Statut">
            @foreach ($onglets as $cle => $libelle)
                <button type="button" class="tab-btn" wire:click="choisirOnglet('{{ $cle }}')" aria-pressed="{{ $statut === $cle ? 'true' : 'false' }}">{{ $libelle }}</button>
            @endforeach
        </div>

        <div class="toolbar" role="search">
            <div class="bp-field">
                <label class="bp-label" for="cas-recherche">Rechercher</label>
                <input class="bp-input" id="cas-recherche" type="search" wire:model.live.debounce.300ms="recherche" placeholder="Numéro de cas ou code de la personne" autocomplete="off" maxlength="100">
            </div>
            <div class="bp-field">
                <label class="bp-label" for="cas-categorie">Catégorie</label>
                <select class="bp-input" id="cas-categorie" wire:model.live="categorie">
                    <option value="">Toutes</option>
                    @foreach ($categories as $c) <option value="{{ $c->id }}">{{ $c->libelle }}</option> @endforeach
                </select>
            </div>
            <div class="bp-field">
                <label class="bp-label" for="cas-violence">Type de violence</label>
                <select class="bp-input" id="cas-violence" wire:model.live="violence">
                    <option value="">Tous</option>
                    @foreach ($violences as $v) <option value="{{ $v->id }}">{{ $v->libelle }}</option> @endforeach
                </select>
            </div>
            <div class="bp-field">
                <label class="bp-label" for="cas-service">Service</label>
                <select class="bp-input" id="cas-service" wire:model.live="service">
                    <option value="">Tous</option>
                    @foreach ($services as $s) <option value="{{ $s->id }}">{{ $s->libelle }}</option> @endforeach
                </select>
            </div>
            @if ($estAdmin)
                <div class="bp-field">
                    <label class="bp-label" for="cas-pair">Pair responsable</label>
                    <select class="bp-input" id="cas-pair" wire:model.live="referent">
                        <option value="">Tous les pairs</option>
                        @foreach ($pairs as $p) <option value="{{ $p->ulid }}">{{ $p->nomComplet() }}</option> @endforeach
                    </select>
                </div>
            @endif
            <div class="bp-field">
                <label class="bp-label" for="cas-du">Faits à partir du</label>
                <input class="bp-input" id="cas-du" type="date" wire:model.live="du" max="{{ now()->format('Y-m-d') }}">
            </div>
            <div class="bp-field">
                <label class="bp-label" for="cas-au">Faits jusqu'au</label>
                <input class="bp-input" id="cas-au" type="date" wire:model.live="au" max="{{ now()->format('Y-m-d') }}">
            </div>
            <div class="bp-field">
                <label class="bp-label" for="cas-sans-suivi">Sans suivi depuis</label>
                <select class="bp-input" id="cas-sans-suivi" wire:model.live="sansSuivi">
                    <option value="">Indifférent</option>
                    @foreach (\App\Livewire\Cas\Index::SANS_SUIVI as $n) <option value="{{ $n }}">{{ $n }} jours ou plus</option> @endforeach
                </select>
            </div>
            @if ($filtresActifs)
                <div class="bp-field toolbar-reset"><button type="button" class="bp-btn bp-btn-ghost bp-btn-sm" wire:click="reinitialiser">Réinitialiser</button></div>
            @endif
        </div>

        <p role="status" class="bp-hint">{{ $cas->total() }} résultat{{ $cas->total() > 1 ? 's' : '' }}<span wire:loading.delay.short> · chargement…</span></p>

        @if ($cas->isEmpty())
            <div class="bp-card bp-card-app" role="status">
                @if ($filtresActifs)
                    <h2>Aucun résultat</h2>
                    <p class="bp-hint">Modifiez ou réinitialisez vos filtres.</p>
                    <button type="button" class="bp-btn bp-btn-secondary bp-btn-sm mt-4" wire:click="reinitialiser">Réinitialiser</button>
                @elseif ($statut === 'corbeille')
                    <h2>La corbeille est vide</h2>
                @elseif ($statut !== '')
                    <h2>Aucun cas dans cet état</h2>
                @else
                    <h2>Aucun cas déclaré</h2>
                    @if ($peutCreer)
                        <p class="bp-hint">Déclarez le premier cas pour une personne accompagnée.</p>
                        <a class="bp-btn bp-btn-primary bp-btn-sm mt-4" href="{{ route($zone.'.cas.creer') }}" wire:navigate>Déclarer un cas</a>
                    @endif
                @endif
            </div>
        @else
            <div class="table-wrap">
                <table class="bp-table bp-table-stack">
                    <caption class="sr-only">Cas déclarés</caption>
                    <thead>
                        <tr>
                            <x-ui.en-tete-tri colonne="numero" libelle="Numéro" :tri="$tri" :sens="$sens" />
                            <x-ui.en-tete-tri colonne="date_faits" libelle="Date des faits" :tri="$tri" :sens="$sens" />
                            <th scope="col">Personne</th>
                            <th scope="col" class="col-secondaire">Catégorie</th>
                            <th scope="col" class="col-secondaire">Violence</th>
                            <th scope="col" class="col-secondaire">Services</th>
                            <th scope="col">Statut</th>
                            @if ($estAdmin) <th scope="col" class="col-secondaire">Responsable</th> @endif
                            <x-ui.en-tete-tri colonne="derniere_activite_le" libelle="Dernier suivi" :tri="$tri" :sens="$sens" class="col-secondaire" />
                            <th scope="col"><span class="sr-only">Actions</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($cas as $c)
                            <tr wire:key="cas-{{ $c->ulid }}">
                                <td data-label="Numéro"><a class="pair-nom" href="{{ route($zone.'.cas.show', $c->ulid) }}" wire:navigate>{{ $c->numero }}</a>@if ($c->danger_imminent) <span class="bp-badge bp-badge-compte-suspendu"><span aria-hidden="true">!</span>Danger imminent</span>@endif</td>
                                <td data-label="Date des faits"><time datetime="{{ $c->date_faits->format('Y-m-d') }}">{{ $c->date_faits->translatedFormat('j M Y') }}</time></td>
                                <td data-label="Personne">{{ $c->victime->code }}@if ($c->victime->estMineur()) <span class="bp-badge bp-badge-en_cours">Mineur(e)</span>@endif</td>
                                <td data-label="Catégorie" class="col-secondaire">{{ $c->categorie->libelle }}</td>
                                <td data-label="Violence" class="col-secondaire">{{ $c->typeViolence->libelle }}</td>
                                <td data-label="Services" class="col-secondaire">{{ $c->typesService->pluck('libelle')->implode(', ') ?: '—' }}</td>
                                <td data-label="Statut">
                                    @if ($c->trashed())
                                        <span class="bp-badge bp-badge-compte-archive"><span aria-hidden="true">▢</span>Supprimé</span>
                                    @else
                                        <x-ui.statut-cas :statut="$c->statut" />
                                    @endif
                                </td>
                                @if ($estAdmin) <td data-label="Responsable" class="col-secondaire">{{ $c->pairResponsable->nomComplet() }}</td> @endif
                                <td data-label="Dernier suivi" class="col-secondaire">@php($act = $c->derniere_activite_le ?? $c->ouvert_le) <time datetime="{{ $act->toIso8601String() }}">{{ $act->translatedFormat('j M Y') }}</time></td>
                                <td data-label="Actions">
                                    @if ($c->trashed())
                                        <x-ui.confirm-btn class="bp-btn bp-btn-secondary bp-btn-sm" :config="\App\Support\Confirmation::fenetre('Restaurer le cas '.$c->numero.' ?', 'Le cas redevient visible de son pair responsable.', 'Restaurer', 'restaurer', [$c->ulid])">Restaurer<span class="sr-only"> le cas {{ $c->numero }}</span></x-ui.confirm-btn>
                                    @else
                                        <a class="bp-btn bp-btn-secondary bp-btn-sm" href="{{ route($zone.'.cas.show', $c->ulid) }}" wire:navigate>Ouvrir<span class="sr-only"> le cas {{ $c->numero }}</span></a>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <x-ui.pagination :pager="$cas" />
        @endif
    </section>
</div>
