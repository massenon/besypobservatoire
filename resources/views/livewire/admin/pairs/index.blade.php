<div>
    <x-ui.page-header titre="Pairs éducateurs" sousTitre="Gérez les comptes des pairs : invitation, suspension, archivage et réaffectation des dossiers.">
        <x-slot:actions>
            @can('create', \App\Models\User::class)
                <a class="bp-btn bp-btn-primary" href="{{ route('admin.pairs.creer') }}" wire:navigate>Inviter un pair</a>
            @endcan
        </x-slot:actions>
    </x-ui.page-header>

    <section aria-labelledby="pairs-kpi">
        <h2 id="pairs-kpi" class="sr-only">Indicateurs clés</h2>
        <div class="kpi-grid mb-6">
            @foreach (['actif' => 'Actifs', 'en_attente' => 'En attente', 'suspendu' => 'Suspendus', 'archive' => 'Archivés'] as $cle => $libelle)
                <button type="button" class="kpi kpi-btn" wire:click="choisirOnglet('{{ $cle }}')" aria-pressed="{{ $onglet === $cle ? 'true' : 'false' }}">
                    <span class="kpi-title">{{ $libelle }}</span>
                    <span class="kpi-value">{{ $compteurs[$cle] }}</span>
                </button>
            @endforeach
        </div>
    </section>

    <section aria-labelledby="pairs-liste">
        <h2 id="pairs-liste" class="sr-only">Liste des pairs</h2>

        <div class="tabs" role="group" aria-label="Statut du compte">
            @foreach (['actif' => 'Actifs', 'en_attente' => 'En attente', 'suspendu' => 'Suspendus', 'archive' => 'Archivés'] as $cle => $libelle)
                <button type="button" class="tab-btn" wire:click="choisirOnglet('{{ $cle }}')" aria-pressed="{{ $onglet === $cle ? 'true' : 'false' }}">
                    {{ $libelle }}@if ($cle === 'en_attente' && $compteurs['en_attente'] > 0) <span class="nav-count" aria-hidden="true">{{ $compteurs['en_attente'] }}</span><span class="sr-only">, {{ $compteurs['en_attente'] }} à traiter</span>@endif
                </button>
            @endforeach
        </div>

        <div class="toolbar" role="search">
            <div class="bp-field">
                <label class="bp-label" for="pairs-recherche">Rechercher</label>
                <input class="bp-input" id="pairs-recherche" type="search" wire:model.live.debounce.300ms="recherche" placeholder="Nom, e-mail ou téléphone" autocomplete="off" maxlength="100">
            </div>
            <div class="bp-field">
                <label class="bp-label" for="pairs-ville">Ville</label>
                <select class="bp-input" id="pairs-ville" wire:model.live="ville">
                    <option value="">Toutes les villes</option>
                    @foreach ($villes as $v) <option value="{{ $v }}">{{ $v }}</option> @endforeach
                </select>
            </div>
            <div class="bp-field">
                <label class="bp-label" for="pairs-2fa">Double authentification</label>
                <select class="bp-input" id="pairs-2fa" wire:model.live="doubleFacteur">
                    <option value="">Indifférent</option>
                    <option value="oui">Activée</option>
                    <option value="non">Non activée</option>
                </select>
            </div>
            @if ($filtresActifs)
                <div class="bp-field toolbar-reset"><button type="button" class="bp-btn bp-btn-ghost bp-btn-sm" wire:click="reinitialiser">Réinitialiser</button></div>
            @endif
        </div>

        <p role="status" class="bp-hint">{{ $pairs->total() }} résultat{{ $pairs->total() > 1 ? 's' : '' }}<span wire:loading.delay.short> · chargement…</span></p>

        @if ($selectionComptes > 0)
            <div class="bulk-bar" role="region" aria-label="Actions sur la sélection">
                <strong>{{ $selectionComptes }} sélectionné{{ $selectionComptes > 1 ? 's' : '' }}</strong>
                <div class="row-actions">
                    @if ($onglet === 'actif')
                        <button type="button" class="bp-btn bp-btn-secondary bp-btn-sm" wire:click="demander('suspendre')">Suspendre</button>
                    @endif
                    @if (in_array($onglet, ['actif', 'suspendu'], true))
                        <button type="button" class="bp-btn bp-btn-secondary bp-btn-sm" wire:click="demander('reaffecter')">Réaffecter les dossiers</button>
                    @endif
                </div>
            </div>
        @endif

        @if ($pairs->isEmpty())
            <div class="bp-card bp-card-app" role="status">
                @if ($filtresActifs)
                    <h2>Aucun résultat</h2>
                    <p class="bp-hint">Modifiez ou réinitialisez vos filtres.</p>
                    <button type="button" class="bp-btn bp-btn-secondary bp-btn-sm mt-4" wire:click="reinitialiser">Réinitialiser</button>
                @else
                    <h2>{{ ['actif' => 'Aucun pair actif', 'en_attente' => 'Aucune inscription en attente', 'suspendu' => 'Aucun pair suspendu', 'archive' => 'Aucun pair archivé'][$onglet] }}</h2>
                    <p class="bp-hint">{{ $onglet === 'en_attente' ? 'Vous êtes à jour.' : 'Invitez un pair pour commencer.' }}</p>
                @endif
            </div>
        @else
            <div class="table-wrap">
                <table class="bp-table bp-table-stack">
                    <caption class="sr-only">Liste des pairs, onglet {{ ['actif' => 'actifs', 'en_attente' => 'en attente', 'suspendu' => 'suspendus', 'archive' => 'archivés'][$onglet] }}</caption>
                    <thead>
                        <tr>
                            <th scope="col" class="col-check">
                                <input type="checkbox" wire:click="selectionnerPage" @checked($selectionComptes > 0 && collect($pairs->items())->every(fn ($p) => in_array($p->ulid, $selection, true))) aria-label="Sélectionner tous les pairs de la page">
                            </th>
                            <x-ui.en-tete-tri colonne="nom" libelle="Pair" :tri="$tri" :sens="$sens" />
                            <x-ui.en-tete-tri colonne="ville" libelle="Ville" :tri="$tri" :sens="$sens" class="col-secondaire" />
                            <th scope="col">Statut</th>
                            <x-ui.en-tete-tri colonne="victimes_count" libelle="Victimes" :tri="$tri" :sens="$sens" />
                            <x-ui.en-tete-tri colonne="cas_ouverts_count" libelle="Cas ouverts" :tri="$tri" :sens="$sens" />
                            <x-ui.en-tete-tri colonne="last_seen_at" libelle="Dernière activité" :tri="$tri" :sens="$sens" class="col-secondaire" />
                            <th scope="col"><span class="sr-only">Actions</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($pairs as $pair)
                            <tr wire:key="pair-{{ $pair->ulid }}">
                                <td class="col-check" data-label="Sélection">
                                    <input type="checkbox" wire:model.live="selection" value="{{ $pair->ulid }}" aria-label="Sélectionner {{ $pair->nomComplet() }}">
                                </td>
                                <td data-label="Pair">
                                    <a class="pair-nom" href="{{ route('admin.pairs.show', $pair->ulid) }}" wire:navigate>{{ $pair->nomComplet() }}</a>
                                    <span class="demande-meta">{{ $pair->email }}</span>
                                </td>
                                <td data-label="Ville" class="col-secondaire">{{ $pair->ville ?? '—' }}</td>
                                <td data-label="Statut">
                                    <x-ui.statut-compte :statut="$pair->statut" />
                                    @if ($pair->aDoubleFacteur()) <span class="bp-badge bp-badge-clos"><span aria-hidden="true">✓</span>2FA</span> @endif
                                </td>
                                <td data-label="Victimes">{{ $pair->victimes_count }}</td>
                                <td data-label="Cas ouverts">{{ $pair->cas_ouverts_count }}</td>
                                <td data-label="Dernière activité" class="col-secondaire">
                                    @if ($pair->last_seen_at) <time datetime="{{ $pair->last_seen_at->toIso8601String() }}">{{ $pair->last_seen_at->translatedFormat('j M Y, H\hi') }}</time> @else <span class="bp-hint">Jamais connecté</span> @endif
                                </td>
                                <td data-label="Actions">
                                    <a class="bp-btn bp-btn-secondary bp-btn-sm" href="{{ route('admin.pairs.show', $pair->ulid) }}" wire:navigate>Ouvrir<span class="sr-only"> la fiche de {{ $pair->nomComplet() }}</span></a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <x-ui.pagination :pager="$pairs" />
        @endif
    </section>

    @if ($action === 'suspendre')
        <x-ui.modal id="dlg-pairs-masse" :titre="'Suspendre '.$selectionComptes.' pair'.($selectionComptes > 1 ? 's' : '')" decrit="Ils sont déconnectés immédiatement et ne peuvent plus se connecter. Leurs dossiers restent rattachés ; vous pourrez les réactiver.">
            <form wire:submit="confirmer" novalidate>
                <div class="bp-field">
                    <label class="bp-label" for="f-motif-masse">Motif <span class="bp-req">(facultatif, réservé au journal)</span></label>
                    <textarea class="bp-input" id="f-motif-masse" wire:model="motif" maxlength="255" autofocus @error('motif') aria-invalid="true" aria-describedby="f-motif-masse-err" @enderror></textarea>
                    @error('motif') <p class="bp-error" id="f-motif-masse-err">{{ $message }}</p> @enderror
                </div>
                <div class="bp-dialog-actions">
                    <button type="button" class="bp-btn bp-btn-secondary" wire:click="annuler">Annuler</button>
                    <button type="submit" class="bp-btn bp-btn-danger" wire:loading.attr="disabled">Suspendre</button>
                </div>
            </form>
        </x-ui.modal>
    @elseif ($action === 'reaffecter')
        <x-ui.modal id="dlg-pairs-masse" titre="Réaffecter les dossiers" decrit="Toutes les personnes accompagnées et tous les cas des pairs sélectionnés passent au pair choisi. L'opération est immédiate et journalisée.">
            <form wire:submit="confirmer" novalidate>
                <p class="bp-alert bp-alert-info" role="status">Éléments transférés : <strong>{{ $apercu['victimes'] }}</strong> personne(s) accompagnée(s) et <strong>{{ $apercu['cas'] }}</strong> cas, depuis {{ $selectionComptes }} pair(s).</p>
                <div class="bp-field">
                    <label class="bp-label" for="f-cible-masse">Pair qui reçoit les dossiers <span class="bp-req">(obligatoire)</span></label>
                    <select class="bp-input" id="f-cible-masse" wire:model="cible" required aria-required="true" autofocus @error('cible') aria-invalid="true" aria-describedby="f-cible-masse-err" @enderror>
                        <option value="">Choisir un pair actif</option>
                        @foreach ($cibles as $c) <option value="{{ $c->ulid }}">{{ $c->nomComplet() }}@if ($c->ville) ({{ $c->ville }})@endif</option> @endforeach
                    </select>
                    @error('cible') <p class="bp-error" id="f-cible-masse-err">{{ $message }}</p> @enderror
                </div>
                <div class="bp-dialog-actions">
                    <button type="button" class="bp-btn bp-btn-secondary" wire:click="annuler">Annuler</button>
                    <button type="submit" class="bp-btn bp-btn-primary" wire:loading.attr="disabled">Réaffecter</button>
                </div>
            </form>
        </x-ui.modal>
    @endif
</div>
