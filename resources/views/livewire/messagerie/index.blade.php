<div>
    <x-ui.page-header titre="Messagerie" sousTitre="Échanges internes entre membres du personnel. La messagerie n'est jamais un canal avec les personnes accompagnées.">
        <x-slot:actions>
            @if ($peutCreer)
                <button type="button" class="bp-btn bp-btn-primary" wire:click="ouvrirDialogue">Nouvelle conversation</button>
            @endif
            @if ($archives)
                <a class="bp-btn bp-btn-secondary" href="{{ route('admin.messages.archives') }}" wire:navigate>Archives importées</a>
            @endif
        </x-slot:actions>
    </x-ui.page-header>

    <section aria-labelledby="chat-kpi">
        <h2 id="chat-kpi" class="sr-only">Indicateurs clés</h2>
        <div class="kpi-grid mb-6">
            <div class="kpi"><span class="kpi-title">Messages non lus</span><span class="kpi-value" data-testid="kpi-non-lus">{{ $totalNonLus }}</span></div>
            <div class="kpi"><span class="kpi-title">Conversations</span><span class="kpi-value">{{ $liste->total() }}</span></div>
        </div>
    </section>

    <section aria-labelledby="chat-liste-titre" @class(['chat-layout', 'has-thread' => $conversation !== null])>
        <div class="chat-liste">
            <h2 id="chat-liste-titre" class="sr-only">Liste des conversations</h2>
            <div class="bp-field">
                <label class="bp-label" for="chat-recherche">Rechercher une conversation</label>
                <input class="bp-input" id="chat-recherche" type="search" wire:model.live.debounce.300ms="recherche" maxlength="100" autocomplete="off" placeholder="Nom, sujet ou numéro de cas">
            </div>
            <p class="sr-only" role="status">{{ $liste->total() }} conversation(s)</p>
            <div wire:loading.delay.short wire:target="recherche" class="bp-hint" role="status">Chargement…</div>
            @if ($liste->isEmpty())
                <div class="chat-vide">
                    <p><strong>{{ $recherche !== '' ? 'Aucun résultat' : 'Aucune conversation pour le moment' }}</strong></p>
                    <p>{{ $recherche !== '' ? 'Modifiez ou effacez votre recherche.' : 'Démarrez une conversation avec un administrateur ou un pair, ou ouvrez l\'onglet « Messages » d\'un cas.' }}</p>
                </div>
            @else
                <ul class="chat-items">
                    @foreach ($liste as $c)
                        @php
                            $n = (int) ($nonLus[$c->id] ?? 0);
                            $autres = $c->participants->where('id', '!=', $acteur->id)->map(fn ($p) => trim($p->prenom.' '.$p->nom))->implode(', ');
                            $nom = $c->cas ? 'Cas '.$c->cas->numero : ($c->sujet ?? 'Conversation');
                        @endphp
                        <li wire:key="conv-{{ $c->ulid }}">
                            <a class="chat-item" href="{{ route('messages.show', $c->ulid) }}" wire:navigate @if ($conversation === $c->ulid) aria-current="page" @endif>
                                <span class="chat-item-nom">{{ $nom }}</span>
                                <span class="chat-item-meta">{{ $autres !== '' ? $autres : 'Sans autre participant' }}</span>
                                <span class="chat-item-date">
                                    @if ($c->dernier_message_le)<time datetime="{{ $c->dernier_message_le->toIso8601String() }}">{{ $c->dernier_message_le->diffForHumans() }}</time>@else Aucun message @endif
                                </span>
                                @if ($n > 0)
                                    <span class="nav-count" aria-hidden="true">{{ $n > 99 ? '99+' : $n }}</span><span class="sr-only">, {{ $n }} non lu(s)</span>
                                @endif
                            </a>
                        </li>
                    @endforeach
                </ul>
                <x-ui.pagination :pager="$liste" />
            @endif
        </div>

        <div class="chat-detail">
            @if ($conversation)
                <a class="breadcrumb-back chat-retour" href="{{ route('messages.index') }}" wire:navigate>&larr; Toutes les conversations</a>
                <livewire:messagerie.fil :conversation="$conversation" :key="'fil-'.$conversation" />
            @else
                <div class="chat-vide chat-placeholder">
                    <p><strong>Choisissez une conversation</strong></p>
                    <p>Les messages sont chiffrés, ne peuvent pas être supprimés et ne doivent contenir aucune information sur une personne accompagnée.</p>
                </div>
            @endif
        </div>
    </section>

    @if ($dialogue)
        <x-ui.modal id="dlg-conversation" titre="Nouvelle conversation" decrit="Un seul destinataire. Le sujet et les messages ne doivent contenir aucun nom, téléphone ou adresse de personne accompagnée.">
            <form wire:submit="creer" novalidate>
                @if ($erreur) <div class="bp-alert bp-alert-danger" role="alert">{{ $erreur }}</div> @endif
                <div class="bp-field">
                    <label class="bp-label" for="f-conv-dest">Destinataire <span class="bp-req">(obligatoire)</span></label>
                    <select class="bp-input" id="f-conv-dest" wire:model="destinataire" required aria-required="true">
                        <option value="">Choisir une personne</option>
                        @foreach ($destinataires as $d)
                            <option value="{{ $d->ulid }}">{{ $d->nomComplet() }} ({{ $d->libelleRole() }})</option>
                        @endforeach
                    </select>
                </div>
                <div class="bp-field">
                    <label class="bp-label" for="f-conv-sujet">Sujet <span class="bp-req">(obligatoire)</span></label>
                    <input class="bp-input" id="f-conv-sujet" type="text" wire:model="sujet" maxlength="150" required aria-required="true" autocomplete="off">
                </div>
                <div class="bp-field">
                    <label class="bp-label" for="f-conv-msg">Premier message <span class="bp-req">(obligatoire)</span></label>
                    <textarea class="bp-input" id="f-conv-msg" rows="4" wire:model="premierMessage" maxlength="2000" required aria-required="true"></textarea>
                </div>
                <div class="bp-dialog-actions">
                    <button type="button" class="bp-btn bp-btn-secondary" wire:click="annuler">Annuler</button>
                    <button type="submit" class="bp-btn bp-btn-primary" wire:loading.attr="disabled" wire:target="creer">Envoyer</button>
                </div>
            </form>
        </x-ui.modal>
    @endif
</div>
