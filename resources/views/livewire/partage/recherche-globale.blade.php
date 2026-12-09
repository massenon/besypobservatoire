<div x-data="rechercheGlobale" @keydown.window="raccourci">
    <button type="button" class="icon-btn" x-ref="declencheur" @click="ouvrir" aria-haspopup="dialog" aria-keyshortcuts="/" title="Rechercher (touche /)" data-testid="ouvrir-recherche">
        <x-ui.icon name="search" /><span class="hidden sm:inline">Rechercher</span>
    </button>
    <dialog class="bp-dialog bp-dialog-recherche" id="recherche-globale" x-ref="dialogue" wire:ignore.self aria-labelledby="recherche-globale-titre" @close="apresFermeture" @click="clicFond">
        <div class="bp-dialog-body">
            <h2 id="recherche-globale-titre" class="mb-2">Rechercher</h2>
            <p class="bp-hint mb-3" id="recherche-globale-aide">Numéro de cas, code de personne, nom exact d'une personne{{ auth()->user()->can('pairs.voir') ? ', nom ou e-mail d\'un pair' : '' }}. Vos résultats se limitent à votre périmètre.</p>
            <div class="bp-field">
                <label class="bp-label" for="recherche-globale-champ">Votre recherche</label>
                <input class="bp-input" id="recherche-globale-champ" type="text" role="searchbox" enterkeyhint="search" x-ref="champ" wire:model.live.debounce.300ms="q" autocomplete="off" maxlength="60" aria-describedby="recherche-globale-aide" data-testid="champ-recherche">
            </div>
            <div role="status" aria-live="polite" data-testid="resultats-recherche">
                @if ($etat === 'attente')
                    <p class="bp-hint">Saisissez au moins 2 caractères.</p>
                @elseif ($etat === 'limite')
                    <p class="bp-alert bp-alert-warning">Trop de recherches en peu de temps. Réessayez dans une minute.</p>
                @elseif ($familles === [])
                    <p><strong>Aucun résultat</strong></p><p class="bp-hint">Vérifiez l'orthographe ou essayez un numéro de cas ou un code de personne.</p>
                @else
                    @php($total = array_sum(array_map(fn ($f) => count($f['lignes']), $familles)))
                    <p class="sr-only">{{ $total }} {{ $total > 1 ? 'résultats affichés' : 'résultat affiché' }}.</p>
                @endif
            </div>
            @if ($etat === 'resultats')
                @foreach ($familles as $f)
                    <section aria-labelledby="rg-{{ $f['cle'] }}" class="mt-3">
                        <h3 id="rg-{{ $f['cle'] }}" class="rg-titre">{{ $f['titre'] }}</h3>
                        <ul class="dsh-liste">
                            @foreach ($f['lignes'] as $l)
                                <li><a class="pair-nom" href="{{ $l['url'] }}" wire:navigate>{{ $l['titre'] }}</a><span class="bp-hint">{{ $l['detail'] }}</span></li>
                            @endforeach
                        </ul>
                        @if ($f['plus'] && $f['tout'])
                            <a href="{{ $f['tout'] }}" wire:navigate>Voir tous les résultats</a>
                        @endif
                    </section>
                @endforeach
            @endif
            <div class="bp-dialog-actions"><button type="button" class="bp-btn bp-btn-secondary" @click="fermer">Fermer</button></div>
        </div>
    </dialog>
</div>
