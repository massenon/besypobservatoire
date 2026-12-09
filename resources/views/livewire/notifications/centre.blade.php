<div>
    <x-ui.page-header titre="Notifications" sousTitre="Vos alertes dans l'application. Elles ne contiennent jamais d'information sur une personne accompagnée.">
        <x-slot:actions>
            @if ($nonLues > 0)
                <button type="button" class="bp-btn bp-btn-secondary" wire:click="toutMarquerLu">Tout marquer comme lu</button>
            @endif
            <a class="bp-btn bp-btn-secondary" href="{{ route('notifications.preferences') }}" wire:navigate>Préférences</a>
        </x-slot:actions>
    </x-ui.page-header>

    <section aria-labelledby="ntf-kpi">
        <h2 id="ntf-kpi" class="sr-only">Indicateurs clés</h2>
        <div class="kpi-grid mb-6">
            <button type="button" class="kpi kpi-btn" wire:click="$set('etat', 'non_lues')" aria-pressed="{{ $etat === 'non_lues' ? 'true' : 'false' }}"><span class="kpi-title">Non lues</span><span class="kpi-value">{{ $nonLues }}</span></button>
            <div class="kpi"><span class="kpi-title">Reçues aujourd'hui</span><span class="kpi-value">{{ $aujourdhui }}</span></div>
        </div>
    </section>

    <section aria-labelledby="ntf-liste">
        <h2 id="ntf-liste" class="sr-only">Liste des notifications</h2>
        <div class="toolbar">
            <div class="bp-field">
                <label class="bp-label" for="ntf-recherche">Rechercher</label>
                <input class="bp-input" id="ntf-recherche" type="search" wire:model.live.debounce.300ms="recherche" maxlength="100" autocomplete="off">
            </div>
            <div class="bp-field">
                <label class="bp-label" for="ntf-etat">État</label>
                <select class="bp-input" id="ntf-etat" wire:model.live="etat">
                    <option value="">Toutes</option>
                    <option value="non_lues">Non lues</option>
                </select>
            </div>
            <div class="bp-field">
                <label class="bp-label" for="ntf-type">Type</label>
                <select class="bp-input" id="ntf-type" wire:model.live="type">
                    <option value="">Tous les types</option>
                    @foreach ($types as $code => $libelle)<option value="{{ $code }}">{{ $libelle }}</option>@endforeach
                </select>
            </div>
            @if ($filtresActifs)
                <div class="toolbar-reset"><button type="button" class="bp-btn bp-btn-secondary" wire:click="reinitialiser">Réinitialiser</button></div>
            @endif
        </div>
        <p class="sr-only" role="status">{{ $liste->total() }} notification(s)</p>
        <div wire:loading.delay.short wire:target="recherche, etat, type" class="bp-hint" role="status">Chargement…</div>

        @if ($liste->isEmpty())
            <div class="chat-vide">
                <p><strong>{{ $filtresActifs ? 'Aucun résultat' : 'Aucune notification' }}</strong></p>
                <p>{{ $filtresActifs ? 'Modifiez ou réinitialisez vos filtres.' : 'Vous serez prévenu ici des attributions, des rappels et des messages.' }}</p>
            </div>
        @else
            <ul class="ntf-liste">
                @foreach ($liste as $n)
                    <li class="ntf {{ $n->read_at ? '' : 'est-non-lue' }}" wire:key="ntf-{{ $n->id }}">
                        <div class="ntf-corps">
                            <button type="button" class="ntf-titre" wire:click="ouvrir('{{ $n->id }}')">
                                @unless ($n->read_at)<span class="ntf-pastille" aria-hidden="true"></span><span class="sr-only">Non lue : </span>@endunless{{ $n->data['titre'] ?? 'Notification' }}
                            </button>
                            <time class="bp-hint" datetime="{{ $n->created_at?->toIso8601String() }}">{{ $n->created_at?->diffForHumans() }}</time>
                        </div>
                        <div class="row-actions">
                            @if ($n->read_at)
                                <button type="button" class="bp-btn bp-btn-secondary bp-btn-sm" wire:click="marquerNonLue('{{ $n->id }}')">Marquer non lue<span class="sr-only"> : {{ $n->data['titre'] ?? 'notification' }}</span></button>
                            @else
                                <button type="button" class="bp-btn bp-btn-secondary bp-btn-sm" wire:click="marquerLue('{{ $n->id }}')">Marquer lue<span class="sr-only"> : {{ $n->data['titre'] ?? 'notification' }}</span></button>
                            @endif
                            <x-ui.confirm-btn class="bp-btn bp-btn-secondary bp-btn-sm" :config="\App\Support\Confirmation::fenetre('Supprimer cette notification ?', 'Elle sera supprimée définitivement.', 'Supprimer', 'supprimer', [$n->id], true)">Supprimer<span class="sr-only"> : {{ $n->data['titre'] ?? 'notification' }}</span></x-ui.confirm-btn>
                        </div>
                    </li>
                @endforeach
            </ul>
            <x-ui.pagination :pager="$liste" />
        @endif
    </section>
</div>
