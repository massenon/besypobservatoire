@php use App\Support\Confirmation as C; @endphp
<div>
    <x-ui.page-header titre="Référentiels" sousTitre="Catégories de cas, types de violence et types de service proposés dans les formulaires. Un élément utilisé ne peut pas être supprimé : désactivez-le.">
        <x-slot:actions>
            @if ($peutModifier)
                <button type="button" class="bp-btn bp-btn-primary" wire:click="creer">Ajouter {{ $article }} {{ $singulier }}</button>
            @endif
        </x-slot:actions>
    </x-ui.page-header>

    <div class="tabs" role="group" aria-label="Référentiel affiché">
        @foreach ($types as $cle => $libelle)
            <button type="button" class="tab-btn" wire:click="choisirType('{{ $cle }}')" aria-pressed="{{ $type === $cle ? 'true' : 'false' }}">{{ $libelle }}</button>
        @endforeach
    </div>

    <section aria-labelledby="ref-liste">
        <h2 id="ref-liste" class="sr-only">{{ $nomType }}</h2>
        <div class="toolbar" role="search">
            <div class="bp-field">
                <label class="bp-label" for="ref-recherche">Rechercher</label>
                <input class="bp-input" id="ref-recherche" type="search" wire:model.live.debounce.300ms="recherche" placeholder="Libellé ou description" autocomplete="off" maxlength="100">
            </div>
            <div class="bp-field">
                <label class="bp-label" for="ref-statut">Statut</label>
                <select class="bp-input" id="ref-statut" wire:model.live="statut">
                    <option value="">Tous</option>
                    <option value="actif">Actifs</option>
                    <option value="inactif">Désactivés</option>
                </select>
            </div>
            @if ($filtresActifs)
                <div class="bp-field toolbar-reset"><button type="button" class="bp-btn bp-btn-ghost bp-btn-sm" wire:click="reinitialiser">Réinitialiser</button></div>
            @endif
        </div>
        <p role="status" class="bp-hint">{{ $elements->total() }} résultat{{ $elements->total() > 1 ? 's' : '' }}<span wire:loading.delay.short> · chargement…</span></p>

        @if ($elements->isEmpty())
            <div class="bp-card bp-card-app" role="status">
                @if ($filtresActifs)
                    <h2>Aucun résultat</h2><p class="bp-hint">Modifiez ou réinitialisez vos filtres.</p>
                @else
                    <h2>Aucun élément</h2><p class="bp-hint">Ajoutez le premier élément de cette liste.</p>
                @endif
            </div>
        @else
            <div class="table-wrap">
                <table class="bp-table bp-table-stack">
                    <caption class="sr-only">{{ $nomType }}, classés par ordre d'affichage</caption>
                    <thead><tr><th scope="col">Libellé</th><th scope="col" class="col-secondaire">Description</th><th scope="col">Cas liés</th><th scope="col">Statut</th><th scope="col">Ordre</th><th scope="col"><span class="sr-only">Actions</span></th></tr></thead>
                    <tbody>
                        @foreach ($elements as $e)
                            <tr wire:key="ref-{{ $type }}-{{ $e->id }}">
                                <td data-label="Libellé"><strong>{{ $e->libelle }}</strong></td>
                                <td data-label="Description" class="col-secondaire">{{ \Illuminate\Support\Str::limit((string) $e->description, 80) ?: '—' }}</td>
                                <td data-label="Cas liés">{{ $e->cas_count }}</td>
                                <td data-label="Statut">@if ($e->actif) <span class="bp-badge bp-badge-clos"><span aria-hidden="true">●</span>Actif</span> @else <span class="bp-badge bp-badge-compte-archive"><span aria-hidden="true">▢</span>Désactivé</span> @endif</td>
                                <td data-label="Ordre">
                                    @if ($peutModifier && ! $filtresActifs)
                                        <div class="row-actions">
                                            <button type="button" class="bp-btn bp-btn-secondary bp-btn-sm" wire:click="deplacer({{ $e->id }}, 'haut')" @disabled($loop->first && $elements->onFirstPage())>Monter<span class="sr-only"> {{ $e->libelle }}</span></button>
                                            <button type="button" class="bp-btn bp-btn-secondary bp-btn-sm" wire:click="deplacer({{ $e->id }}, 'bas')" @disabled($loop->last && ! $elements->hasMorePages())>Descendre<span class="sr-only"> {{ $e->libelle }}</span></button>
                                        </div>
                                    @else
                                        {{ $e->ordre }}
                                    @endif
                                </td>
                                <td data-label="Actions">
                                    @if ($peutModifier)
                                        <div class="row-actions">
                                            <button type="button" class="bp-btn bp-btn-secondary bp-btn-sm" wire:click="modifier({{ $e->id }})">Modifier<span class="sr-only"> {{ $e->libelle }}</span></button>
                                            <x-ui.confirm-btn class="bp-btn bp-btn-secondary bp-btn-sm" :config="C::fenetre(($e->actif ? 'Désactiver' : 'Activer').' « '.$e->libelle.' » ?', $e->actif ? 'Cet élément n\'apparaîtra plus dans les formulaires. Les dossiers existants le conservent. Vous pourrez le réactiver.' : 'Cet élément réapparaîtra dans les formulaires.', $e->actif ? 'Désactiver' : 'Activer', 'basculer', [$e->id], $e->actif)">{{ $e->actif ? 'Désactiver' : 'Activer' }}<span class="sr-only"> {{ $e->libelle }}</span></x-ui.confirm-btn>
                                            @can('referentiels.supprimer')
                                                @if ($e->cas_count === 0)
                                                    <x-ui.confirm-btn class="bp-btn bp-btn-danger bp-btn-sm" :config="C::fenetre('Supprimer « '.$e->libelle.' » ?', 'Cet élément n\'est utilisé par aucun cas. Il sera supprimé définitivement de la liste.', 'Supprimer', 'supprimer', [$e->id], true)">Supprimer<span class="sr-only"> {{ $e->libelle }}</span></x-ui.confirm-btn>
                                                @else
                                                    <span class="bp-hint">Utilisé par {{ $e->cas_count }} cas : désactivez-le plutôt.</span>
                                                @endif
                                            @endcan
                                        </div>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <x-ui.pagination :pager="$elements" />
            @if ($filtresActifs) <p class="bp-hint">Le réordonnancement est disponible sans filtre.</p> @endif
        @endif
    </section>

    @if ($formulaire)
        <x-ui.modal id="dlg-referentiel" :titre="($edition ? 'Modifier ' : 'Ajouter ').$article.' '.$singulier">
            <form wire:submit="enregistrer" novalidate>
                <x-ui.lw-field name="libelle" label="Libellé" required maxlength="120" autofocus />
                <div class="bp-field">
                    <label class="bp-label" for="f-description">Description</label>
                    <textarea class="bp-input" id="f-description" wire:model="description" maxlength="500" rows="3" @error('description') aria-invalid="true" @enderror></textarea>
                    @error('description') <p class="bp-error">{{ $message }}</p> @enderror
                </div>
                <x-ui.lw-field name="couleur" label="Couleur (facultative)" placeholder="#RRGGBB" hint="Format #RRGGBB." maxlength="7" />
                <label class="bp-check"><input type="checkbox" wire:model="actif"><span>Actif (proposé dans les formulaires)</span></label>
                <p class="bp-hint">L'identifiant technique (slug) est généré à la création et ne change plus.</p>
                <div class="bp-dialog-actions">
                    <button type="button" class="bp-btn bp-btn-secondary" wire:click="fermer">Annuler</button>
                    <button type="submit" class="bp-btn bp-btn-primary" wire:loading.attr="disabled">{{ $edition ? 'Enregistrer' : 'Ajouter' }}</button>
                </div>
            </form>
        </x-ui.modal>
    @endif
</div>
