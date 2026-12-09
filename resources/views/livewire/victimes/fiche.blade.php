@php
    use App\Support\Confirmation as C;
    $code = $victime->code;
    $photo = $onglet === 'pieces' ? $pieces->firstWhere('type', \App\Domain\Enums\TypePieceJointe::Photo) : null;
@endphp
<div>
    <x-ui.page-header :titre="'Fiche '.$code" sousTitre="Dossier d'une personne accompagnée. Chaque ouverture de cette fiche est enregistrée dans le journal d'accès.">
        <x-slot:actions>
            @if (! $supprimee)
                @can('update', $victime)
                    <a class="bp-btn bp-btn-secondary" href="{{ route($zone.'.victimes.modifier', $victime->ulid) }}" wire:navigate>Modifier</a>
                @endcan
                @can('reaffecter', $victime)
                    @if ($pairs->isNotEmpty())
                        <x-ui.confirm-btn class="bp-btn bp-btn-secondary" :config="C::fenetre('Changer le pair référent de la fiche '.$code, 'La fiche et tous ses cas passent au pair choisi. L\'opération est journalisée.', 'Changer de référent', 'executer', ['changer-referent'], false, [C::choix('cible', 'Nouveau pair référent', $pairs->map(fn ($p) => [$p->ulid, $p->nomComplet().($p->ville ? ' ('.$p->ville.')' : '')]))])">Changer de référent</x-ui.confirm-btn>
                    @endif
                @endcan
                @can('delete', $victime)
                    <x-ui.confirm-btn class="bp-btn bp-btn-danger" :config="C::fenetre('Supprimer la fiche '.$code.' ?', $nbCas > 0 ? 'Les '.$nbCas.' cas de cette personne seront supprimés avec elle. Vous pourrez restaurer le tout depuis la corbeille.' : 'La fiche sera placée dans la corbeille. Vous pourrez la restaurer.', 'Continuer', 'executer', ['supprimer'], true, [C::zone('motif', 'Motif de la suppression', true, 'N\'indiquez aucun nom ni détail personnel.'), C::saisie('mot', 'Saisissez « '.$code.' » pour confirmer', $code), C::comprends()], [C::fenetre('Confirmez avec votre mot de passe', 'Suppression de la fiche '.$code.'. Cette action sensible demande votre mot de passe.', 'Supprimer la fiche', 'executer', [], true, [C::motDePasse()])])">Supprimer</x-ui.confirm-btn>
                @endcan
            @else
                @can('restore', $victime)
                    <x-ui.confirm-btn class="bp-btn bp-btn-primary" :config="C::fenetre('Restaurer la fiche '.$code.' ?', 'La fiche et les cas supprimés avec elle redeviennent visibles.', 'Restaurer', 'executer', ['restaurer'])">Restaurer</x-ui.confirm-btn>
                @endcan
            @endif
        </x-slot:actions>
    </x-ui.page-header>

    <p class="mb-4">
        @if ($supprimee) <span class="bp-badge bp-badge-compte-archive"><span aria-hidden="true">▢</span>Fiche supprimée</span> @endif
        @if ($victime->estMineur()) <span class="bp-badge bp-badge-en_cours">Personne mineure</span> @endif
        @if ($victime->consentement_actif) <span class="bp-badge bp-badge-clos"><span aria-hidden="true">✓</span>Consentement actif</span>
        @else <span class="bp-badge bp-badge-compte-suspendu"><span aria-hidden="true">!</span>Consentement absent ou retiré</span> @endif
        @if ($victime->tranche_age === \App\Domain\Enums\TrancheAge::NonPrecise) <span class="bp-badge bp-badge-en_attente">Âge à vérifier</span> @endif
    </p>

    @if (! $victime->consentement_actif && ! $supprimee)
        <div class="bp-alert bp-alert-warning" role="status">Aucun consentement actif : n'ajoutez pas de nouvelles informations sans le recueillir à nouveau (onglet « Consentements »).</div>
    @endif

    <section aria-labelledby="fiche-kpi">
        <h2 id="fiche-kpi" class="sr-only">Résumé</h2>
        <div class="kpi-grid mb-6">
            <div class="kpi"><span class="kpi-title">Cas</span><span class="kpi-value">{{ $nbCas }}</span></div>
            <div class="kpi"><span class="kpi-title">Tranche d'âge</span><span class="kpi-value kpi-small">{{ $victime->tranche_age->libelle() }}</span></div>
            <div class="kpi"><span class="kpi-title">Dernière activité d'un cas</span><span class="kpi-value kpi-small">{{ $dernierSuivi ? \Illuminate\Support\Carbon::parse($dernierSuivi)->translatedFormat('j M Y') : 'Aucune' }}</span></div>
            <div class="kpi"><span class="kpi-title">Enregistrée le</span><span class="kpi-value kpi-small">{{ $victime->created_at?->translatedFormat('j M Y') }}</span></div>
        </div>
    </section>

    <div class="tabs" role="tablist" aria-label="Sections de la fiche">
        @foreach (['resume' => 'Résumé', 'cas' => 'Cas', 'consentements' => 'Consentements', 'pieces' => 'Pièces jointes', 'historique' => 'Historique'] as $cle => $libelle)
            <button type="button" class="tab-btn" role="tab" id="tab-{{ $cle }}" aria-controls="panneau" aria-selected="{{ $onglet === $cle ? 'true' : 'false' }}" wire:click="choisirOnglet('{{ $cle }}')">{{ $libelle }}</button>
        @endforeach
    </div>

    <div id="panneau" role="tabpanel" aria-labelledby="tab-{{ $onglet }}" tabindex="0">
        <div wire:loading.delay.short wire:target="choisirOnglet" class="bp-hint" role="status">Chargement…</div>

        @if ($onglet === 'resume')
            <div class="bp-card bp-card-app">
                <h2 class="mb-4">Identité</h2>
                <dl class="recap">
                    <div><dt>Nom</dt><dd>{{ $victime->nomComplet() }}</dd></div>
                    <div><dt>Genre</dt><dd>{{ $victime->genre->libelle() }}</dd></div>
                    <div><dt>Naissance</dt><dd>{{ $victime->dateNaissance()?->translatedFormat('j F Y') ?? 'Non renseignée' }}</dd></div>
                    <div><dt>Situation</dt><dd>{{ $victime->situation_matrimoniale->libelle() }}</dd></div>
                    <div><dt>Profession</dt><dd>{{ $victime->profession ?: '—' }}</dd></div>
                </dl>
                <h2 class="mb-4">Contact et localisation</h2>
                <dl class="recap">
                    <div><dt>Téléphone</dt><dd>{{ $victime->telephone ?: '—' }}</dd></div>
                    <div><dt>E-mail</dt><dd>{{ $victime->email ?: '—' }}</dd></div>
                    <div><dt>Lieu</dt><dd>{{ collect([$victime->ville, $victime->region, $victime->pays])->filter()->implode(', ') ?: '—' }}</dd></div>
                    <div><dt>Adresse</dt><dd>{{ $victime->adresse ?: '—' }}</dd></div>
                </dl>
                @if ($victime->estMineur() && $victime->representant_legal)
                    <h2 class="mb-4">Représentant légal</h2>
                    <dl class="recap">
                        <div><dt>Nom</dt><dd>{{ $victime->representant_legal['nom'] ?? '—' }}</dd></div>
                        <div><dt>Lien</dt><dd>{{ $victime->representant_legal['lien'] ?? '—' }}</dd></div>
                        <div><dt>Téléphone</dt><dd>{{ $victime->representant_legal['telephone'] ?? '—' }}</dd></div>
                    </dl>
                @endif
                @if ($victime->estMineur() && $victime->contexte_protection)
                    <h2 class="mb-4">Contexte de protection</h2>
                    <dl class="recap">
                        <div><dt>Scolarisation</dt><dd>{{ $victime->contexte_protection['scolarisation'] ?? '—' }}</dd></div>
                        <div><dt>Situation familiale</dt><dd>{{ $victime->contexte_protection['famille'] ?? '—' }}</dd></div>
                        <div><dt>Adulte de confiance</dt><dd>{{ $victime->contexte_protection['adulte_confiance'] ?? '—' }}</dd></div>
                    </dl>
                @endif
                @if ($voirSensibles && ($victime->orientation_sexuelle || $victime->identite_genre))
                    <h2 class="mb-4">Données sensibles (consenties)</h2>
                    <dl class="recap">
                        <div><dt>Orientation</dt><dd>{{ $victime->orientation_sexuelle ?: '—' }}</dd></div>
                        <div><dt>Identité de genre</dt><dd>{{ $victime->identite_genre ?: '—' }}</dd></div>
                    </dl>
                @endif
                <h2 class="mb-4">Suivi</h2>
                <dl class="recap">
                    <div><dt>Pair référent</dt><dd>{{ $victime->pairReferent->nomComplet() }}</dd></div>
                </dl>
            </div>
        @elseif ($onglet === 'cas')
            <div class="row-actions mb-4">
                @if (! $supprimee && $victime->consentement_actif)
                    <a class="bp-btn bp-btn-primary bp-btn-sm" href="{{ route($zone.'.cas.creer', ['victime' => $victime->ulid]) }}" wire:navigate>Déclarer un cas</a>
                @endif
            </div>
            @if ($cas->isEmpty())
                <div class="bp-card bp-card-app" role="status"><h2>Aucun cas</h2><p class="bp-hint">Aucun cas n'est encore rattaché à cette personne.</p></div>
            @else
                <div class="table-wrap">
                    <table class="bp-table bp-table-stack">
                        <caption class="sr-only">Cas de cette personne</caption>
                        <thead><tr><th scope="col">Numéro</th><th scope="col">Faits</th><th scope="col">Catégorie</th><th scope="col">Violence</th><th scope="col">Statut</th></tr></thead>
                        <tbody>
                            @foreach ($cas as $c)
                                <tr wire:key="c-{{ $c->ulid }}">
                                    <td data-label="Numéro"><a class="pair-nom" href="{{ route($zone.'.cas.show', $c->ulid) }}" wire:navigate>{{ $c->numero }}</a></td>
                                    <td data-label="Faits">{{ $c->date_faits->translatedFormat('j M Y') }}</td>
                                    <td data-label="Catégorie">{{ $c->categorie->libelle }}</td>
                                    <td data-label="Violence">{{ $c->typeViolence->libelle }}</td>
                                    <td data-label="Statut"><span class="bp-badge bp-badge-{{ $c->statut->value }}">{{ $c->statut->libelle() }}</span></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <x-ui.pagination :pager="$cas" />
            @endif
        @elseif ($onglet === 'consentements')
            <div class="row-actions mb-4">
                @can('gererConsentement', $victime)
                    @if (! $supprimee)
                        <button type="button" class="bp-btn bp-btn-secondary bp-btn-sm" wire:click="ouvrirConsentement">Recueillir un nouveau consentement</button>
                        @if ($victime->consentement_actif)
                            <x-ui.confirm-btn class="bp-btn bp-btn-danger bp-btn-sm" :config="C::fenetre('Retirer le consentement de la fiche '.$code.' ?', 'Un retrait déclenche un message aux administrateurs (droits des personnes). La fiche reste, mais aucune nouvelle information ne doit être ajoutée.', 'Retirer le consentement', 'executer', ['retirer-consentement'], true, [C::comprends()])">Retirer le consentement</x-ui.confirm-btn>
                        @endif
                    @endif
                @endcan
            </div>
            @if ($consentements->isEmpty())
                <div class="bp-card bp-card-app" role="status"><h2>Aucun consentement enregistré</h2></div>
            @else
                <div class="table-wrap">
                    <table class="bp-table bp-table-stack">
                        <caption class="sr-only">Historique des consentements (ajout seul)</caption>
                        <thead><tr><th scope="col">Date</th><th scope="col">Décision</th><th scope="col">Moyen</th><th scope="col">Texte</th><th scope="col">Partage</th><th scope="col">Recueilli par</th></tr></thead>
                        <tbody>
                            @foreach ($consentements as $k)
                                <tr wire:key="k-{{ $k->id }}">
                                    <td data-label="Date"><time datetime="{{ $k->recueilli_le->toIso8601String() }}">{{ $k->recueilli_le->translatedFormat('j M Y, H\hi') }}</time></td>
                                    <td data-label="Décision">@if ($k->accorde) <span class="bp-badge bp-badge-clos"><span aria-hidden="true">✓</span>Accordé</span> @else <span class="bp-badge bp-badge-compte-suspendu"><span aria-hidden="true">!</span>Retiré</span> @endif</td>
                                    <td data-label="Moyen">{{ $k->moyen_recueil->libelle() }}</td>
                                    <td data-label="Texte">{{ $k->texte->version }}</td>
                                    <td data-label="Partage">{{ $k->partage_autorise ? 'Autorisé' : 'Non' }}</td>
                                    <td data-label="Recueilli par">{{ $k->recueilliPar?->nomComplet() ?? 'Import / système' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        @elseif ($onglet === 'pieces')
            @can('gererPieces', $victime)
                @if (! $supprimee)
                    <form wire:submit="ajouterPiece" novalidate class="bp-card bp-card-app mb-4">
                        <h2 class="mb-2">Ajouter une pièce</h2>
                        <p class="bp-hint">JPEG, PNG, WebP ou PDF, 5 Mo au maximum. Stockage privé, images ré-encodées.</p>
                        <div class="grid-2">
                            <div class="bp-field">
                                <label class="bp-label" for="f-fichier">Fichier <span class="bp-req">(obligatoire)</span></label>
                                <input class="bp-input" id="f-fichier" type="file" wire:model="fichier" accept="image/jpeg,image/png,image/webp,application/pdf" @error('fichier') aria-invalid="true" aria-describedby="f-fichier-err" @enderror>
                                @error('fichier') <p class="bp-error" id="f-fichier-err">{{ $message }}</p> @enderror
                            </div>
                            <div class="bp-field">
                                <label class="bp-label" for="f-type-piece">Nature</label>
                                <select class="bp-input" id="f-type-piece" wire:model="typePiece">
                                    <option value="document">Document</option>
                                    @if ($photosAutorisees) <option value="photo">Photo</option> @endif
                                </select>
                            </div>
                        </div>
                        <div class="form-actions"><button type="submit" class="bp-btn bp-btn-primary" wire:loading.attr="disabled" wire:target="ajouterPiece,fichier">Ajouter</button></div>
                    </form>
                @endif
            @endcan
            @if ($pieces->isEmpty())
                <div class="bp-card bp-card-app" role="status"><h2>Aucune pièce jointe</h2></div>
            @else
                @if ($photo)
                    <figure class="mb-4"><img class="photo-victime" src="{{ route('pieces.telecharger', ['ulid' => $photo->ulid, 'apercu' => 1]) }}" alt="Photo de la fiche {{ $code }}" width="160" height="160"></figure>
                @endif
                <div class="table-wrap">
                    <table class="bp-table bp-table-stack">
                        <caption class="sr-only">Pièces jointes de la fiche</caption>
                        <thead><tr><th scope="col">Fichier</th><th scope="col">Nature</th><th scope="col">Taille</th><th scope="col">Ajouté</th><th scope="col"><span class="sr-only">Actions</span></th></tr></thead>
                        <tbody>
                            @foreach ($pieces as $p)
                                <tr wire:key="p-{{ $p->ulid }}">
                                    <td data-label="Fichier">{{ $p->nom_original }}</td>
                                    <td data-label="Nature">{{ $p->type->libelle() }}</td>
                                    <td data-label="Taille">{{ number_format($p->taille / 1024, 0, ',', ' ') }} Ko</td>
                                    <td data-label="Ajouté"><time datetime="{{ $p->created_at?->toIso8601String() }}">{{ $p->created_at?->translatedFormat('j M Y') }}</time> par {{ $p->ajoutePar?->nomComplet() ?? '—' }}</td>
                                    <td data-label="Actions">
                                        <div class="row-actions">
                                            <a class="bp-btn bp-btn-secondary bp-btn-sm" href="{{ route('pieces.telecharger', $p->ulid) }}" download>Télécharger<span class="sr-only"> {{ $p->nom_original }}</span></a>
                                            @can('gererPieces', $victime)
                                                @if (! $supprimee)
                                                    <x-ui.confirm-btn class="bp-btn bp-btn-danger bp-btn-sm" :config="C::fenetre('Retirer cette pièce jointe ?', 'Le fichier « '.$p->nom_original.' » sera supprimé du stockage. Cette action est définitive.', 'Retirer', 'retirerPieceConfirmee', [$p->ulid], true)">Retirer<span class="sr-only"> {{ $p->nom_original }}</span></x-ui.confirm-btn>
                                                @endif
                                            @endcan
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        @else
            @if ($activites->isEmpty())
                <div class="bp-card bp-card-app" role="status"><h2>Aucun événement</h2></div>
            @else
                <div class="table-wrap">
                    <table class="bp-table bp-table-stack">
                        <caption class="sr-only">{{ $estAdmin ? 'Journal de la fiche' : 'Chronologie de la fiche' }}</caption>
                        <thead><tr><th scope="col">Date</th><th scope="col">Événement</th><th scope="col">Par</th>@if ($estAdmin)<th scope="col">Réseau</th>@endif</tr></thead>
                        <tbody>
                            @foreach ($activites as $a)
                                <tr wire:key="a-{{ $a->id }}">
                                    <td data-label="Date"><time datetime="{{ $a->created_at?->toIso8601String() }}">{{ $a->created_at?->translatedFormat('j M Y, H\hi') }}</time></td>
                                    <td data-label="Événement">{{ $evenements[$a->event] ?? $a->event ?? $a->description }}</td>
                                    <td data-label="Par">{{ $a->causer instanceof \App\Models\User ? ($a->causer->is(auth()->user()) ? 'Vous' : $a->causer->nomComplet()) : 'Système' }}</td>
                                    @if ($estAdmin)<td data-label="Réseau">{{ $a->ip ?? '—' }}</td>@endif
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <x-ui.pagination :pager="$activites" />
            @endif
        @endif
    </div>

    @if ($dialogueConsentement)
        <x-ui.modal id="dlg-consentement" titre="Recueillir un nouveau consentement" decrit="Le nouveau consentement s'ajoute à l'historique ; il ne remplace pas les précédents.">
            <form wire:submit="recueillirConsentement" novalidate>
                <div class="bp-field">
                    <label class="bp-label" for="f-moyen-c">Moyen de recueil <span class="bp-req">(obligatoire)</span></label>
                    <select class="bp-input" id="f-moyen-c" wire:model="moyen" autofocus @error('moyen') aria-invalid="true" aria-describedby="f-moyen-c-err" @enderror>
                        <option value="">Choisir…</option>
                        @foreach ($moyens as $m) <option value="{{ $m->value }}">{{ $m->libelle() }}</option> @endforeach
                    </select>
                    @error('moyen') <p class="bp-error" id="f-moyen-c-err">{{ $message }}</p> @enderror
                </div>
                <label class="bp-check"><input type="checkbox" wire:model="partage"><span>Partage avec un autre pair ou un administrateur accepté.</span></label>
                @unless ($victime->estMineur())
                    <label class="bp-check"><input type="checkbox" wire:model="sensibles"><span>Collecte facultative de l'orientation et de l'identité de genre acceptée.</span></label>
                @endunless
                <div class="bp-dialog-actions">
                    <button type="button" class="bp-btn bp-btn-secondary" wire:click="fermerConsentement">Annuler</button>
                    <button type="submit" class="bp-btn bp-btn-primary" wire:loading.attr="disabled">Enregistrer le consentement</button>
                </div>
            </form>
        </x-ui.modal>
    @endif
</div>
