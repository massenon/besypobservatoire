@php
    use App\Support\Confirmation;
    $configExport = Confirmation::fenetre(
        'Exporter « '.$tableau->titre.' »',
        'Le fichier est produit sur le serveur, ne contient aucun nom ni récit, et son téléchargement est enregistré dans le journal. Périmètre : '.$periode.($estAdmin ? '' : ' ; vos cas seulement').'. Confirmez avec votre mot de passe.',
        'Exporter',
        'exporter',
        champs: [
            Confirmation::choix('format', 'Format du fichier', array_map(fn ($f) => [$f->value, $f->libelle()], $formats)),
            Confirmation::motDePasse(),
        ],
    );
@endphp
<div>
    <x-ui.page-header titre="Rapports" sousTitre="Statistiques calculées sur les cas non supprimés. Aucun nom, aucun récit : uniquement des effectifs.">
        <x-slot:actions>
            @if ($peutExporter)
                <x-ui.confirm-btn :config="$configExport" class="bp-btn-primary" data-testid="exporter-rapport"><x-ui.icon name="download" /> Exporter</x-ui.confirm-btn>
            @endif
        </x-slot:actions>
    </x-ui.page-header>

    <div class="tabs" role="group" aria-label="Rapport">
        @foreach ($types as $t)
            <button type="button" class="tab-btn" wire:click="choisirOnglet('{{ $t->value }}')" aria-pressed="{{ $onglet === $t->value ? 'true' : 'false' }}">{{ $t->libelle() }}</button>
        @endforeach
    </div>

    <section aria-labelledby="rap-filtres">
        <h2 id="rap-filtres" class="sr-only">Filtres</h2>
        <div class="toolbar">
            <div class="bp-field">
                <label class="bp-label" for="rap-annee">Année</label>
                <select class="bp-input" id="rap-annee" wire:model.live="annee">
                    <option value="toutes">Toutes les années</option>
                    @foreach ($annees as $a) <option value="{{ $a }}">{{ $a }}</option> @endforeach
                </select>
            </div>
            <div class="bp-field">
                <label class="bp-label" for="rap-mois">Mois</label>
                <select class="bp-input" id="rap-mois" wire:model.live="mois" @disabled($annee === '' || $annee === 'toutes' || $du !== '' || $au !== '')>
                    <option value="">Toute l'année</option>
                    @foreach (['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'] as $i => $nom)
                        <option value="{{ $i + 1 }}">{{ $nom }}</option>
                    @endforeach
                </select>
            </div>
            <div class="bp-field">
                <label class="bp-label" for="rap-du">Faits à partir du</label>
                <input class="bp-input" id="rap-du" type="date" wire:model.live="du">
            </div>
            <div class="bp-field">
                <label class="bp-label" for="rap-au">Faits jusqu'au</label>
                <input class="bp-input" id="rap-au" type="date" wire:model.live="au">
            </div>
            @if ($type === \App\Domain\Enums\TypeRapport::Pair && $estAdmin)
                <div class="bp-field">
                    <label class="bp-label" for="rap-pair">Pair éducateur</label>
                    <select class="bp-input" id="rap-pair" wire:model.live="pair">
                        <option value="">Tous les pairs</option>
                        @foreach ($pairs as $p) <option value="{{ $p->ulid }}">{{ $p->nomComplet() }}</option> @endforeach
                    </select>
                </div>
            @endif
            @if ($type === \App\Domain\Enums\TypeRapport::Violence)
                <div class="bp-field">
                    <label class="bp-label" for="rap-categorie">Catégorie</label>
                    <select class="bp-input" id="rap-categorie" wire:model.live="categorie">
                        <option value="">Toutes</option>
                        @foreach ($categories as $c) <option value="{{ $c->id }}">{{ $c->libelle }}</option> @endforeach
                    </select>
                </div>
            @endif
            @if ($type === \App\Domain\Enums\TypeRapport::Categorie)
                <div class="bp-field">
                    <label class="bp-label" for="rap-violence">Type de violence</label>
                    <select class="bp-input" id="rap-violence" wire:model.live="violence">
                        <option value="">Tous</option>
                        @foreach ($violences as $v) <option value="{{ $v->id }}">{{ $v->libelle }}</option> @endforeach
                    </select>
                </div>
            @endif
            <div class="toolbar-reset"><button type="button" class="bp-btn bp-btn-secondary" wire:click="reinitialiser">Réinitialiser</button></div>
        </div>
    </section>

    <section aria-labelledby="rap-titre" class="mt-4">
        <h2 id="rap-titre">{{ $tableau->titre }}</h2>
        <p class="bp-hint" data-testid="rapport-periode">{{ $periode }}. Calculé le {{ $calculeLe->format('d/m/Y à H:i') }}.</p>

        @if ($graphique !== null && $tableau->aDesDonnees())
            <figure class="rap-graphique" x-data="graphiqueRapport" data-graphique="{{ json_encode($graphique, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) }}" wire:key="graphique-{{ $onglet }}-{{ md5(json_encode($graphique)) }}" wire:ignore>
                <div class="rap-canvas"><canvas role="img" aria-label="Graphique : {{ $tableau->libelleSerie }} — {{ $tableau->titre }}. Les mêmes valeurs sont dans le tableau ci-dessous."></canvas></div>
                <figcaption class="bp-hint">Les valeurs du graphique figurent dans le tableau ci-dessous.@if ($tableau->masque) Les effectifs masqués ne sont pas représentés.@endif</figcaption>
            </figure>
        @endif

        @if (! $tableau->aDesDonnees())
            <div class="bp-card bp-card-app" role="status"><h3>Aucune donnée sur cette période</h3><p class="bp-hint">Élargissez la période ou changez les filtres.</p></div>
        @else
            <div class="table-wrap" tabindex="0" role="region" aria-label="Tableau : {{ $tableau->titre }}">
                <table class="bp-table" data-testid="rapport-tableau">
                    <caption class="sr-only">{{ $tableau->legende }} {{ $periode }}.</caption>
                    <thead><tr>@foreach ($tableau->colonnes as $i => $col) <th scope="col" @if ($i > 0) class="num" @endif>{{ $col }}</th> @endforeach</tr></thead>
                    <tbody>
                        @foreach ($tableau->lignes as $ligne)
                            <tr>
                                <th scope="row">{{ $ligne['libelle'] }}</th>
                                @foreach ($ligne['valeurs'] as $j => $v)
                                    <td class="num">{{ $v === null && $tableau->estPourcentage($j) ? '—' : $tableau->afficher($v, $tableau->estPourcentage($j)) }}</td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                    @if ($tableau->totaux !== [])
                        <tfoot><tr><th scope="row">Total</th>
                            @foreach ($tableau->totaux as $j => $v) <td class="num">{{ $v === null && $tableau->estPourcentage($j) ? '—' : $tableau->afficher($v, $tableau->estPourcentage($j)) }}</td> @endforeach
                        </tr></tfoot>
                    @endif
                </table>
            </div>
        @endif
        @foreach ($tableau->notes as $note) <p class="bp-hint mt-2">{{ $note }}</p> @endforeach
    </section>
</div>
