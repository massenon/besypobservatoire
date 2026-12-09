@php
    use App\Support\Confirmation as C;
    $base = config('besypo.messagerie.sondage_ms', 5000);
    $maxMs = config('besypo.messagerie.sondage_max_ms', 30000);
    $jour = null;
@endphp
{{-- Sondage adaptatif : 5 s tant que des messages arrivent, de plus en plus lent sinon, ARRÊTÉ quand l'onglet est masqué (messagerie.js). --}}
<section class="chat" aria-labelledby="chat-titre" x-data="sondage" data-base="{{ $base }}" data-max="{{ $maxMs }}" data-methode="$refresh" data-version="{{ $version }}"
         @visibilitychange.document="reveil" @input="activite" @click="activite">
    <header class="chat-tete">
        <div>
            <h2 id="chat-titre" class="chat-titre">{{ $titre }}</h2>
            <p class="bp-hint">
                @if ($cas)
                    Conversation du cas, réservée au personnel qui le suit.
                    @if (! empty($afficherLienCas))
                        <a href="{{ route($zone.'.cas.show', $cas->ulid) }}" wire:navigate>Ouvrir le cas {{ $cas->numero }}</a>
                    @endif
                @else
                    Entre : {{ $participants->map(fn ($p) => trim($p->prenom.' '.$p->nom))->implode(', ') }}.
                @endif
            </p>
        </div>
    </header>

    <div class="chat-fil" role="log" aria-live="polite" aria-relevant="additions" aria-label="Messages" tabindex="0" x-data="filScroll" data-version="{{ $version }}">
        @if ($plusAnciens)
            <button type="button" class="bp-btn bp-btn-secondary bp-btn-sm chat-plus" wire:click="plus">Afficher les messages précédents</button>
        @endif
        @forelse ($messages as $m)
            @php
                $mien = $m->user_id === $acteur->id;
                $jourMessage = $m->created_at?->translatedFormat('l j F Y');
            @endphp
            @if ($jourMessage !== $jour)
                @php($jour = $jourMessage)
                <p class="chat-jour"><span>{{ $jourMessage }}</span></p>
            @endif
            <article class="chat-msg {{ $mien ? 'chat-msg-moi' : 'chat-msg-autre' }}" wire:key="msg-{{ $m->id }}" aria-label="Message de {{ $mien ? 'vous' : ($m->auteur?->nomComplet() ?? 'un compte supprimé') }}">
                <header class="chat-msg-tete">
                    <strong>{{ $mien ? 'Vous' : ($m->auteur?->nomComplet() ?? 'Compte supprimé') }}</strong>
                    @if ($m->auteur && ! $mien)<span class="chat-role">{{ $m->auteur->libelleRole() }}</span>@endif
                    <time datetime="{{ $m->created_at?->toIso8601String() }}">{{ $m->created_at?->translatedFormat('H\hi') }}</time>
                </header>
                @if ($m->masque && ! $estAdmin)
                    <p class="chat-masque">Message masqué par un administrateur.</p>
                @else
                    @if ($m->masque)
                        <p class="chat-masque"><span class="bp-badge bp-badge-compte-suspendu"><span aria-hidden="true">!</span>Masqué</span> Motif : {{ $m->masque_motif }}</p>
                    @endif
                    {{-- Texte brut : échappé, retours à la ligne conservés, aucun lien cliquable. --}}
                    <p class="chat-texte">{{ $m->contenu }}</p>
                @endif
                <footer class="chat-msg-pied">
                    @if ($mien && $lectureAutre && $m->created_at && $m->created_at->lte($lectureAutre))
                        <span class="chat-lu"><span aria-hidden="true">✓✓</span> Lu</span>
                    @elseif ($mien)
                        <span class="chat-lu chat-lu-non"><span aria-hidden="true">✓</span> Envoyé</span>
                    @endif
                    @if ($estAdmin && ! $conversation?->estArchive())
                        @if ($m->masque)
                            <x-ui.confirm-btn class="bp-btn bp-btn-secondary bp-btn-sm" :config="C::fenetre('Rétablir ce message ?', 'Le message redevient visible de tous les participants.', 'Rétablir', 'retablirConfirme', [$m->id])">Rétablir<span class="sr-only"> le message de {{ $m->auteur?->nomComplet() ?? 'un compte supprimé' }}</span></x-ui.confirm-btn>
                        @else
                            <x-ui.confirm-btn class="bp-btn bp-btn-secondary bp-btn-sm" :config="C::fenetre('Masquer ce message ?', 'Le message sera caché aux participants non administrateurs ; il reste conservé et pourra être rétabli. Le motif est obligatoire.', 'Masquer', 'masquerConfirme', [$m->id], true, [C::zone('motif', 'Motif du masquage', true, 'N\'indiquez aucun nom ni détail personnel.')])">Masquer<span class="sr-only"> le message de {{ $m->auteur?->nomComplet() ?? 'un compte supprimé' }}</span></x-ui.confirm-btn>
                        @endif
                    @endif
                </footer>
            </article>
        @empty
            <p class="chat-vide">Aucun message. Écrivez le premier.</p>
        @endforelse
    </div>

    @if ($peutEcrire)
        <form class="chat-compose" wire:submit="envoyer" novalidate>
            <div class="bp-field">
                <label class="bp-label" for="chat-texte">Votre message</label>
                <textarea class="bp-input" id="chat-texte" rows="2" maxlength="{{ $max }}" wire:model="texte" x-data="composeur" @keydown.enter="entree"
                          aria-describedby="chat-aide{{ $erreur ? ' chat-erreur' : '' }}" @if ($erreur) aria-invalid="true" @endif autocomplete="off"></textarea>
                <p class="bp-hint" id="chat-aide">Entrée envoie, Maj+Entrée fait un saut de ligne. Texte brut, {{ $max }} caractères au plus. N'écrivez aucun nom, téléphone ni adresse de personne accompagnée.</p>
                @if ($erreur)
                    <p class="bp-error" id="chat-erreur" role="alert">{{ $erreur }}</p>
                @endif
            </div>
            <div class="chat-actions">
                @if ($erreur)
                    <button type="button" class="bp-btn bp-btn-secondary" wire:click="envoyer">Réessayer</button>
                @endif
                <button type="submit" class="bp-btn bp-btn-primary" wire:loading.attr="disabled" wire:target="envoyer">Envoyer</button>
            </div>
        </form>
    @else
        <p class="bp-hint">Vous pouvez lire cette conversation mais pas y écrire.</p>
    @endif
</section>
