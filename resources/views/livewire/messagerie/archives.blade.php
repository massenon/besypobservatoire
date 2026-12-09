<div>
    <x-ui.page-header titre="Archives de messagerie" sousTitre="Historique importé de l'ancien système, en lecture seule. Chaque ouverture est enregistrée dans le journal d'accès.">
        <x-slot:actions>
            <a class="bp-btn bp-btn-secondary" href="{{ route('messages.index') }}" wire:navigate>Messagerie</a>
        </x-slot:actions>
    </x-ui.page-header>

    <section aria-labelledby="arch-kpi">
        <h2 id="arch-kpi" class="sr-only">Indicateurs clés</h2>
        <div class="kpi-grid mb-6">
            <div class="kpi"><span class="kpi-title">Archives</span><span class="kpi-value">{{ $liste->total() }}</span></div>
        </div>
    </section>

    <section aria-labelledby="arch-liste" @class(['chat-layout', 'has-thread' => $ouverte !== null])>
        <div class="chat-liste">
            <h2 id="arch-liste" class="sr-only">Liste des archives</h2>
            <div class="bp-field">
                <label class="bp-label" for="arch-recherche">Rechercher par code de personne</label>
                <input class="bp-input" id="arch-recherche" type="search" wire:model.live.debounce.300ms="recherche" maxlength="100" autocomplete="off">
            </div>
            <p class="sr-only" role="status">{{ $liste->total() }} archive(s)</p>
            @if ($liste->isEmpty())
                <div class="chat-vide"><p><strong>Aucune archive</strong></p><p>Aucune conversation importée ne correspond à votre périmètre.</p></div>
            @else
                <ul class="chat-items">
                    @foreach ($liste as $c)
                        <li wire:key="arch-{{ $c->ulid }}">
                            <button type="button" class="chat-item chat-item-btn" wire:click="ouvrir('{{ $c->ulid }}')" @if ($ouverte?->id === $c->id) aria-current="true" @endif>
                                <span class="chat-item-nom">Personne {{ $c->victime?->code ?? 'inconnue' }}</span>
                                <span class="chat-item-meta">{{ $c->messages_count }} message(s)</span>
                                <span class="chat-item-date">@if ($c->dernier_message_le)<time datetime="{{ $c->dernier_message_le->toIso8601String() }}">{{ $c->dernier_message_le->translatedFormat('j M Y') }}</time>@endif</span>
                            </button>
                        </li>
                    @endforeach
                </ul>
                <x-ui.pagination :pager="$liste" />
            @endif
        </div>

        <div class="chat-detail">
            @if ($ouverte && $messages)
                <button type="button" class="breadcrumb-back chat-retour bp-link" wire:click="fermer">&larr; Toutes les archives</button>
                <section class="chat" aria-labelledby="arch-titre">
                    <header class="chat-tete"><h2 id="arch-titre" class="chat-titre">Archive : personne {{ $ouverte->victime?->code ?? 'inconnue' }}</h2><p class="bp-hint">Lecture seule. Cette conversation n'est jamais réutilisée comme canal actif.</p></header>
                    <div class="chat-fil" role="log" aria-label="Messages archivés" tabindex="0">
                        @foreach ($messages as $m)
                            <article class="chat-msg {{ $m->de_victime ? 'chat-msg-autre' : 'chat-msg-moi' }}" wire:key="am-{{ $m->id }}">
                                <header class="chat-msg-tete">
                                    <strong>{{ $m->de_victime ? 'Personne accompagnée' : ($m->auteur?->nomComplet() ?? 'Personnel') }}</strong>
                                    <time datetime="{{ $m->created_at?->toIso8601String() }}">{{ $m->created_at?->translatedFormat('j M Y, H\hi') }}</time>
                                </header>
                                <p class="chat-texte">{{ $m->contenu }}</p>
                            </article>
                        @endforeach
                    </div>
                    <nav class="pager" aria-label="Pagination des messages">
                        <button type="button" class="bp-btn bp-btn-secondary bp-btn-sm" wire:click="previousPage('messages')" @disabled($messages->onFirstPage())>Précédents</button>
                        <span>Page {{ $messages->currentPage() }} sur {{ $messages->lastPage() }}</span>
                        <button type="button" class="bp-btn bp-btn-secondary bp-btn-sm" wire:click="nextPage('messages')" @disabled(! $messages->hasMorePages())>Suivants</button>
                    </nav>
                </section>
            @else
                <div class="chat-vide chat-placeholder"><p><strong>Choisissez une archive</strong></p><p>Les messages importés sont affichés en lecture seule.</p></div>
            @endif
        </div>
    </section>
</div>
