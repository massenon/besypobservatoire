{{-- Sondage de 30 s, arrêté quand l'onglet est masqué (messagerie.js) ; la méthode appelée diffuse aussi le compteur de messages. --}}
<div class="cloche" x-data="sondage" data-base="{{ config('besypo.notifications.sondage_cloche_ms', 30000) }}" data-max="{{ config('besypo.notifications.sondage_cloche_ms', 30000) }}" data-methode="actualiser" data-version="{{ $nonLues }}"
     @visibilitychange.document="reveil" wire:keydown.escape="fermer" wire:click.outside="fermer">
    <button type="button" class="icon-btn" wire:click="deplier" aria-haspopup="true" aria-expanded="{{ $ouvert ? 'true' : 'false' }}" aria-controls="cloche-panneau"
            aria-label="Notifications, {{ $nonLues }} non lue{{ $nonLues > 1 ? 's' : '' }}" data-testid="cloche">
        <x-ui.icon name="bell" />
        @if ($nonLues > 0)<span class="cloche-badge" aria-hidden="true">{{ $nonLues > 9 ? '9+' : $nonLues }}</span>@endif
    </button>
    <span class="sr-only" role="status" aria-live="polite">{{ $nonLues }} notification{{ $nonLues > 1 ? 's' : '' }} non lue{{ $nonLues > 1 ? 's' : '' }}</span>
    @if ($ouvert)
        <div class="bp-card bp-card-app cloche-panneau" id="cloche-panneau" role="region" aria-label="Dernières notifications">
            @forelse ($recentes as $n)
                <button type="button" class="cloche-item {{ $n->read_at ? '' : 'est-non-lue' }}" wire:click="ouvrir('{{ $n->id }}')" wire:key="cl-{{ $n->id }}">
                    @unless ($n->read_at)<span class="sr-only">Non lue : </span>@endunless
                    <span class="cloche-item-titre">{{ $n->data['titre'] ?? 'Notification' }}</span>
                    <time class="cloche-item-date" datetime="{{ $n->created_at?->toIso8601String() }}">{{ $n->created_at?->diffForHumans() }}</time>
                </button>
            @empty
                <p class="bp-hint p-3">Aucune notification.</p>
            @endforelse
            <a class="bp-btn bp-btn-secondary bp-btn-sm cloche-tout" href="{{ route('notifications.index') }}" wire:navigate wire:click="fermer">Tout voir</a>
        </div>
    @endif
</div>
