@php
    use App\Support\Confirmation as C;
    $numero = $cas->numero;
    $victime = $cas->victime;
    $mineur = $victime->estMineur();
@endphp
<div>
    <x-ui.page-header :titre="'Cas '.$numero" sousTitre="Dossier de violence. Chaque ouverture de cette fiche et chaque affichage du récit sont enregistrés dans le journal d'accès.">
        <x-slot:actions>
            @if (! $supprime)
                @if ($peutSuivi)
                    <button type="button" class="bp-btn bp-btn-primary" wire:click="ouvrirSuivi">Ajouter un suivi</button>
                @endif
                @if ($peutModifier)
                    <a class="bp-btn bp-btn-secondary" href="{{ route($zone.'.cas.modifier', $cas->ulid) }}" wire:navigate>Modifier</a>
                @endif
                @can('delete', $cas)
                    <x-ui.confirm-btn class="bp-btn bp-btn-danger" :config="C::fenetre('Supprimer le cas '.$numero.' ?', 'Le cas sera placé dans la corbeille avec ses '.$nbSuivis.' suivi(s) ; il disparaît des listes du pair. Vous pourrez le restaurer.', 'Supprimer le cas', 'executer', ['supprimer'], true, [C::zone('motif', 'Motif de la suppression', true, 'N\'indiquez aucun nom ni détail personnel.'), C::comprends()])">Supprimer</x-ui.confirm-btn>
                @endcan
            @else
                @can('restore', $cas)
                    <x-ui.confirm-btn class="bp-btn bp-btn-primary" :config="C::fenetre('Restaurer le cas '.$numero.' ?', 'Le cas redevient visible de son pair responsable.', 'Restaurer', 'executer', ['restaurer'])">Restaurer</x-ui.confirm-btn>
                @endcan
            @endif
        </x-slot:actions>
    </x-ui.page-header>

    <p class="mb-4">
        @if ($supprime) <span class="bp-badge bp-badge-compte-archive"><span aria-hidden="true">▢</span>Cas supprimé</span>
        @else <x-ui.statut-cas :statut="$cas->statut" /> @endif
        @if ($mineur) <span class="bp-badge bp-badge-en_cours">Personne mineure</span> @endif
        @if ($cas->danger_imminent) <span class="bp-badge bp-badge-compte-suspendu"><span aria-hidden="true">!</span>Danger imminent</span> @endif
        @if ($cas->sans_consentement) <span class="bp-badge bp-badge-cas-sans-consentement"><span aria-hidden="true">◇</span>Sans consentement actif</span> @endif
        @if ($cas->priorite !== \App\Domain\Enums\PrioriteCas::Normale) <span class="bp-badge bp-badge-transmis">Priorité {{ mb_strtolower($cas->priorite->libelle()) }}</span> @endif
    </p>

    @if ($cas->danger_imminent && ! $supprime && ! $cas->statut->estFinal())
        <div class="bp-alert bp-alert-danger" role="status">Danger imminent signalé pour cette personne : prévenez un administrateur sans attendre.</div>
    @endif
    @if (! $consentementActif && ! $supprime)
        <div class="bp-alert bp-alert-warning" role="status">La personne n'a pas de consentement actif. Recueillez-le à nouveau sur sa fiche ; en cas d'urgence, un nouveau suivi reste possible avec une justification (motif et commentaire), signalée aux administrateurs.</div>
    @endif
    @if ($cas->statut->estFinal() && ! $supprime)
        <div class="bp-alert bp-alert-info" role="status">Ce cas est « {{ $cas->statut->libelle() }} » (statut final) : il est en lecture seule. {{ $estAdmin ? 'Vous pouvez le rouvrir.' : 'Un administrateur peut le rouvrir.' }}</div>
    @elseif ($ageNonPrecise && ! $supprime && ! $estAdmin)
        <div class="bp-alert bp-alert-warning" role="status">L'âge de la personne n'est pas précisé : précisez-le sur sa fiche. Tant qu'il ne l'est pas, seul un administrateur peut terminer ce cas (clôture, perdu de vue, abandon).</div>
    @endif

    @if (count($statutsPossibles) > 0 || $peutAttribuer)
        <div class="row-actions mb-4" role="group" aria-label="Changer le statut ou le responsable du cas">
            @foreach ($statutsPossibles as $b)
                @php
                    $champs = $b['motif'] ? [C::zone('motif', $b['cle'] === 'rouvrir' ? 'Motif de la réouverture' : $b['vers']->libelleMotif(), true, 'N\'indiquez aucun nom ni détail personnel.')] : [];
                    $texte = $b['cle'] === 'rouvrir' ? 'Le cas repasse « En cours » et redevient modifiable. La réouverture est journalisée.' : $b['vers']->descriptionAction();
                    if ($b['vers']->estFinal() && $ageNonPrecise) { $texte .= ' Attention : l\'âge de la personne n\'est pas précisé ; en tant qu\'administrateur, vous le terminez sous votre responsabilité (journalisé).'; }
                @endphp
                <x-ui.confirm-btn class="bp-btn bp-btn-secondary bp-btn-sm" :config="C::fenetre($b['libelle'].' ('.$numero.') ?', $texte, $b['libelle'], 'executer', [$b['cle']], false, $champs)">{{ $b['libelle'] }}</x-ui.confirm-btn>
            @endforeach
            @if ($peutAttribuer)
                <x-ui.confirm-btn class="bp-btn bp-btn-secondary bp-btn-sm" :config="C::fenetre('Attribuer le cas '.$numero.' à un autre pair ?', 'Le pair choisi devient responsable du cas et le voit dans sa liste. Il ne verra ni la fiche de la personne ni ses autres cas. L\'attribution est journalisée sans identité'.($mineur ? ' ; seuls les pairs formés « mineurs » sont proposés.' : '.'), 'Attribuer', 'executer', ['attribuer'], false, [C::choix('pair', 'Nouveau pair responsable', $pairsAttribuables->map(fn ($p) => [$p->ulid, $p->nomComplet().($p->ville ? ' ('.$p->ville.')' : '')])->all()), C::zone('motif', 'Motif de l\'attribution', true, 'N\'indiquez aucun nom ni détail personnel.')])">Attribuer à un autre pair</x-ui.confirm-btn>
            @endif
        </div>
    @endif

    <section aria-labelledby="cas-kpi">
        <h2 id="cas-kpi" class="sr-only">Résumé</h2>
        <div class="kpi-grid mb-6">
            <div class="kpi"><span class="kpi-title">Personne</span><span class="kpi-value kpi-small">{{ $victime->code }}</span></div>
            <div class="kpi"><span class="kpi-title">Pair responsable</span><span class="kpi-value kpi-small">{{ $cas->pairResponsable->nomComplet() }}@if ($cas->pair_responsable_id !== $victime->pair_referent_id)<span class="bp-hint"> (attribué)</span>@endif</span></div>
            <div class="kpi"><span class="kpi-title">Suivis</span><span class="kpi-value">{{ $nbSuivis }}</span></div>
            <div class="kpi"><span class="kpi-title">Dernière activité</span><span class="kpi-value kpi-small">{{ $dernierSuivi->translatedFormat('j M Y') }}</span></div>
        </div>
    </section>

    <div class="tabs" role="tablist" aria-label="Sections du cas">
        @foreach (['resume' => 'Résumé', 'suivi' => 'Suivi', 'messages' => 'Messages', 'victime' => 'Victime', 'pieces' => 'Pièces jointes', 'historique' => 'Historique'] as $cle => $libelle)
            @continue($cle === 'messages' && ! $peutMessages)
            <button type="button" class="tab-btn" role="tab" id="tab-{{ $cle }}" aria-controls="panneau" aria-selected="{{ $onglet === $cle ? 'true' : 'false' }}" wire:click="choisirOnglet('{{ $cle }}')">{{ $libelle }}</button>
        @endforeach
    </div>

    <div id="panneau" role="tabpanel" aria-labelledby="tab-{{ $onglet }}" tabindex="0">
        <div wire:loading.delay.short wire:target="choisirOnglet" class="bp-hint" role="status">Chargement…</div>

        @if ($onglet === 'resume')
            <div class="bp-card bp-card-app">
                <h2 class="mb-4">Les faits</h2>
                <dl class="recap">
                    <div><dt>Date</dt><dd>{{ $cas->date_faits->translatedFormat('j F Y') }}@if ($cas->heure_faits) à {{ substr($cas->heure_faits, 0, 5) }}@endif</dd></div>
                    <div><dt>Lieu</dt><dd>{{ $cas->lieu ?: '—' }}</dd></div>
                    <div><dt>Catégorie</dt><dd>{{ $cas->categorie->libelle }}</dd></div>
                    <div><dt>Violence</dt><dd>{{ $cas->typeViolence->libelle }}</dd></div>
                    <div><dt>Services</dt><dd>{{ $cas->typesService->pluck('libelle')->implode(', ') ?: '—' }}</dd></div>
                    <div><dt>Ouvert le</dt><dd>{{ $cas->ouvert_le->translatedFormat('j F Y') }}@if ($cas->clos_le), clos le {{ $cas->clos_le->translatedFormat('j F Y') }}@endif</dd></div>
                </dl>

                <h2 class="mb-4">Récit et mesures de protection</h2>
                @if ($recitVisible)
                    <div class="recit" tabindex="0" aria-label="Récit du cas"><p class="recit-texte">{{ $recit ?? '' }}</p></div>
                    @if ($cas->mesures_protection)
                        <dl class="recap"><div><dt>Mesures de protection</dt><dd>{{ $cas->mesures_protection }}</dd></div></dl>
                    @endif
                    <button type="button" class="bp-btn bp-btn-secondary bp-btn-sm mb-4" wire:click="masquerRecit">Masquer le récit</button>
                @else
                    <p class="bp-hint">Le récit est chiffré. Son affichage est enregistré dans le journal d'accès.</p>
                    <button type="button" class="bp-btn bp-btn-secondary bp-btn-sm mb-4" wire:click="afficherRecit">Afficher le récit</button>
                @endif

                @if ($cas->signalement || $peutSignaler)
                    <h2 class="mb-4">Signalement</h2>
                    @if ($cas->signalement)
                        <dl class="recap">
                            <div><dt>Date</dt><dd>{{ \Illuminate\Support\Carbon::parse($cas->signalement['date'] ?? now())->translatedFormat('j F Y') }}</dd></div>
                            <div><dt>Autorité</dt><dd>{{ $cas->signalement['autorite'] ?? '—' }}</dd></div>
                            <div><dt>Référence</dt><dd>{{ $cas->signalement['reference'] ?? '—' }}</dd></div>
                        </dl>
                    @else
                        <p class="bp-hint">Aucun signalement enregistré.</p>
                    @endif
                    @if ($peutSignaler)
                        <button type="button" class="bp-btn bp-btn-secondary bp-btn-sm" wire:click="ouvrirSignalement">{{ $cas->signalement ? 'Remplacer le signalement' : 'Enregistrer un signalement' }}</button>
                    @endif
                @endif
            </div>

            @if ($estAdmin && ($derogations->isNotEmpty() || $attributions->isNotEmpty()))
                <div class="bp-card bp-card-app mt-4">
                    @if ($derogations->isNotEmpty())
                        <h2 class="mb-2">Enregistrements sans consentement actif</h2>
                        <p class="bp-hint">Justifications saisies par les pairs (ajout seul). Les administrateurs ont été notifiés.</p>
                        <ul class="liste-simple">
                            @foreach ($derogations as $d)
                                <li wire:key="d-{{ $d->ulid }}"><time datetime="{{ $d->created_at?->toIso8601String() }}">{{ $d->created_at?->translatedFormat('j M Y, H\hi') }}</time> par {{ $d->auteur?->nomComplet() ?? '—' }} : <strong>{{ $d->motif->libelle }}</strong>{{ $d->suivi_id ? ' (suivi)' : ' (déclaration)' }}. {{ $d->commentaire }}</li>
                            @endforeach
                        </ul>
                    @endif
                    @if ($attributions->isNotEmpty())
                        <h2 class="mb-2 mt-4">Historique d'attribution</h2>
                        <ul class="liste-simple">
                            @foreach ($attributions as $at)
                                <li wire:key="at-{{ $at->ulid }}"><time datetime="{{ $at->created_at?->toIso8601String() }}">{{ $at->created_at?->translatedFormat('j M Y, H\hi') }}</time> : {{ $at->dePair?->nomComplet() ?? '—' }} → {{ $at->versPair?->nomComplet() ?? '—' }}, par {{ $at->attribuePar?->nomComplet() ?? '—' }}. Motif : {{ $at->motif }}</li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            @endif
        @elseif ($onglet === 'suivi')
            @if ($suivis->isEmpty())
                <div class="bp-card bp-card-app" role="status"><h2>Aucun suivi</h2><p class="bp-hint">Consignez ici chaque action menée. Un suivi ne peut être ni modifié ni supprimé : une correction s'ajoute comme un nouveau suivi.</p>
                    @if ($peutSuivi) <button type="button" class="bp-btn bp-btn-primary bp-btn-sm mt-4" wire:click="ouvrirSuivi">Ajouter un suivi</button> @endif
                </div>
            @else
                <p class="bp-hint">Les suivis sont en ajout seul. Plus récent d'abord.</p>
                <ol class="chrono" aria-label="Chronologie des suivis">
                    @foreach ($suivis as $s)
                        <li class="chrono-item" wire:key="s-{{ $s->ulid }}">
                            <div class="chrono-tete">
                                <time datetime="{{ $s->date_suivi->toIso8601String() }}"><strong>{{ $s->date_suivi->translatedFormat('j M Y, H\hi') }}</strong></time>
                                <span>par {{ $s->auteur?->nomComplet() ?? 'Import / système' }}</span>
                                @if ($s->qualification) <span class="bp-badge bp-badge-ouvert">{{ $s->qualification }}</span> @endif
                                @if ($s->statut_apres) <span class="bp-hint">Statut : </span><x-ui.statut-cas :statut="$s->statut_apres" /> @endif
                                @if (in_array($s->id, $rectifies, true)) <span class="bp-badge bp-badge-en_cours">Rectifié</span> @endif
                                @if ($s->sans_consentement) <span class="bp-badge bp-badge-cas-sans-consentement"><span aria-hidden="true">◇</span>Sans consentement actif</span> @endif
                                @if ($s->masque) <span class="bp-badge bp-badge-compte-suspendu"><span aria-hidden="true">▢</span>Masqué</span> @endif
                            </div>
                            @if ($s->rectifie)
                                <p class="bp-hint">Rectifie le suivi du {{ $s->rectifie->date_suivi->translatedFormat('j M Y, H\hi') }}.</p>
                            @endif
                            @if ($s->masque && ! $estAdmin)
                                <p class="bp-hint">Ce suivi a été masqué par un administrateur.</p>
                            @else
                                @if ($s->masque) <p class="bp-hint">Masqué par un administrateur. Motif : {{ $s->motif_masquage }}</p> @endif
                                @if ($s->action) <p><strong>Action menée :</strong> {{ $s->action }}</p> @endif
                                @if ($s->suivi) <p><strong>Suivi :</strong> {{ $s->suivi }}</p> @endif
                            @endif
                            <div class="row-actions">
                                @if ($peutSuivi && ! $s->masque)
                                    <button type="button" class="bp-btn bp-btn-secondary bp-btn-sm" wire:click="ouvrirSuivi('{{ $s->ulid }}')">Rectifier<span class="sr-only"> le suivi du {{ $s->date_suivi->translatedFormat('j M Y, H\hi') }}</span></button>
                                @endif
                                @if ($peutMasquer)
                                    @if ($s->masque)
                                        <x-ui.confirm-btn class="bp-btn bp-btn-secondary bp-btn-sm" :config="C::fenetre('Rétablir ce suivi ?', 'Le contenu redevient visible de son pair responsable.', 'Rétablir', 'retablirSuiviConfirme', [$s->ulid])">Rétablir<span class="sr-only"> le suivi du {{ $s->date_suivi->translatedFormat('j M Y, H\hi') }}</span></x-ui.confirm-btn>
                                    @else
                                        <x-ui.confirm-btn class="bp-btn bp-btn-danger bp-btn-sm" :config="C::fenetre('Masquer ce suivi ?', 'Le contenu sera caché au pair responsable ; il reste conservé et pourra être rétabli. Le motif est obligatoire.', 'Masquer', 'masquerSuiviConfirme', [$s->ulid], true, [C::zone('motif', 'Motif du masquage', true, 'N\'indiquez aucun nom ni détail personnel.')])">Masquer<span class="sr-only"> le suivi du {{ $s->date_suivi->translatedFormat('j M Y, H\hi') }}</span></x-ui.confirm-btn>
                                    @endif
                                @endif
                            </div>
                        </li>
                    @endforeach
                </ol>
                <x-ui.pagination :pager="$suivis" />
            @endif
        @elseif ($onglet === 'messages')
            <h2 class="sr-only">Messages du cas</h2>
            <p class="bp-hint mb-3">Messagerie interne du personnel qui suit ce cas. Jamais de contact avec la personne accompagnée : n'écrivez ici aucun nom, téléphone ni adresse.</p>
            <livewire:messagerie.fil :cas="$cas->ulid" :key="'fil-cas-'.$cas->ulid" />
        @elseif ($onglet === 'victime')
            <div class="bp-card bp-card-app">
                <h2 class="mb-4">La personne accompagnée</h2>
                <dl class="recap">
                    <div><dt>Code</dt><dd>{{ $victime->code }}</dd></div>
                    <div><dt>Personne</dt><dd>@if ($mineur) {{ $victime->initiales() }} (mineur(e)) @elseif ($peutVoirIdentite) {{ $victime->nomComplet() }} @else <span class="bp-hint">Identité réservée au pair référent et aux administrateurs</span> @endif</dd></div>
                    <div><dt>Genre</dt><dd>{{ $victime->genre->libelle() }}</dd></div>
                    <div><dt>Tranche d'âge</dt><dd>{{ $victime->tranche_age->libelle() }}</dd></div>
                    @if ($peutVoirIdentite)<div><dt>Ville</dt><dd>{{ $victime->ville ?: '—' }}</dd></div>@endif
                    <div><dt>Consentement</dt><dd>{{ $victime->consentement_actif ? 'Actif' : 'Absent ou retiré' }}</dd></div>
                </dl>
                @if ($peutVoirVictime)
                    <a class="bp-btn bp-btn-secondary bp-btn-sm" href="{{ route($zone.'.victimes.show', $victime->ulid) }}" wire:navigate>Ouvrir la fiche de la personne</a>
                @endif
            </div>
        @elseif ($onglet === 'pieces')
            @if ($peutPieces)
                <form wire:submit="ajouterPiece" novalidate class="bp-card bp-card-app mb-4">
                    <h2 class="mb-2">Ajouter une pièce</h2>
                    <p class="bp-hint">JPEG, PNG, WebP ou PDF, 5 Mo au maximum. Stockage privé, images ré-encodées.</p>
                    <div class="bp-field">
                        <label class="bp-label" for="f-fichier-cas">Fichier <span class="bp-req">(obligatoire)</span></label>
                        <input class="bp-input" id="f-fichier-cas" type="file" wire:model="fichier" accept="image/jpeg,image/png,image/webp,application/pdf" @error('fichier') aria-invalid="true" aria-describedby="f-fichier-cas-err" @enderror>
                        @error('fichier') <p class="bp-error" id="f-fichier-cas-err">{{ $message }}</p> @enderror
                    </div>
                    <div class="form-actions"><button type="submit" class="bp-btn bp-btn-primary" wire:loading.attr="disabled" wire:target="ajouterPiece,fichier">Ajouter</button></div>
                </form>
            @endif
            @if ($pieces->isEmpty())
                <div class="bp-card bp-card-app" role="status"><h2>Aucune pièce jointe</h2></div>
            @else
                <div class="table-wrap">
                    <table class="bp-table bp-table-stack">
                        <caption class="sr-only">Pièces jointes du cas</caption>
                        <thead><tr><th scope="col">Fichier</th><th scope="col">Taille</th><th scope="col">Ajouté</th><th scope="col"><span class="sr-only">Actions</span></th></tr></thead>
                        <tbody>
                            @foreach ($pieces as $p)
                                <tr wire:key="p-{{ $p->ulid }}">
                                    <td data-label="Fichier">{{ $p->nom_original }}</td>
                                    <td data-label="Taille">{{ number_format($p->taille / 1024, 0, ',', ' ') }} Ko</td>
                                    <td data-label="Ajouté"><time datetime="{{ $p->created_at?->toIso8601String() }}">{{ $p->created_at?->translatedFormat('j M Y') }}</time> par {{ $p->ajoutePar?->nomComplet() ?? '—' }}</td>
                                    <td data-label="Actions">
                                        <div class="row-actions">
                                            <a class="bp-btn bp-btn-secondary bp-btn-sm" href="{{ route('pieces.telecharger', $p->ulid) }}" download>Télécharger<span class="sr-only"> {{ $p->nom_original }}</span></a>
                                            @if ($peutPieces && ($estAdmin || $p->ajoute_par_id === auth()->id()))
                                                <x-ui.confirm-btn class="bp-btn bp-btn-danger bp-btn-sm" :config="C::fenetre('Retirer cette pièce jointe ?', 'Le fichier « '.$p->nom_original.' » sera supprimé du stockage. Cette action est définitive.', 'Retirer', 'retirerPieceConfirmee', [$p->ulid], true)">Retirer<span class="sr-only"> {{ $p->nom_original }}</span></x-ui.confirm-btn>
                                            @endif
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
                        <caption class="sr-only">{{ $estAdmin ? 'Journal du cas' : 'Chronologie du cas' }}</caption>
                        <thead><tr><th scope="col">Date</th><th scope="col">Événement</th><th scope="col">Par</th>@if ($estAdmin)<th scope="col">Réseau</th>@endif</tr></thead>
                        <tbody>
                            @foreach ($activites as $a)
                                <tr wire:key="a-{{ $a->id }}">
                                    <td data-label="Date"><time datetime="{{ $a->created_at?->toIso8601String() }}">{{ $a->created_at?->translatedFormat('j M Y, H\hi') }}</time></td>
                                    <td data-label="Événement">
                                        {{ $evenements[$a->event] ?? $a->event ?? $a->description }}
                                        @if ($a->event === 'cas.statut_change')
                                            : {{ \App\Domain\Enums\StatutCas::tryFrom((string) $a->getExtraProperty('de'))?->libelle() }} → {{ \App\Domain\Enums\StatutCas::tryFrom((string) $a->getExtraProperty('vers'))?->libelle() }}
                                        @elseif ($a->event === 'cas.modifie' && is_array($a->getExtraProperty('champs')))
                                            <span class="bp-hint">({{ count($a->getExtraProperty('champs')) }} champ(s))</span>
                                        @endif
                                    </td>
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

    @if ($dialogueSuivi)
        <x-ui.modal id="dlg-suivi" :titre="$rectifieUlid ? 'Ajouter un suivi rectificatif' : 'Ajouter un suivi'" :decrit="$rectifieUlid ? 'Le suivi d\'origine reste visible : ce nouveau suivi le rectifie.' : 'Un suivi ne pourra plus être modifié après enregistrement. Au moins l\'action menée ou le suivi est obligatoire.'">
            <form wire:submit="enregistrerSuivi" novalidate>
                @error('suivi.general') <div class="bp-alert bp-alert-danger" role="alert">{{ $message }}</div> @enderror
                <div class="grid-2">
                    <div class="bp-field">
                        <label class="bp-label" for="f-suivi-date">Date et heure</label>
                        <input class="bp-input" id="f-suivi-date" type="datetime-local" wire:model="suivi.dateSuivi" max="{{ now()->format('Y-m-d\TH:i') }}" @error('suivi.dateSuivi') aria-invalid="true" aria-describedby="f-suivi-date-err" @enderror>
                        @error('suivi.dateSuivi') <p class="bp-error" id="f-suivi-date-err">{{ $message }}</p> @enderror
                    </div>
                    <div class="bp-field">
                        <label class="bp-label" for="f-suivi-qualif">Qualification</label>
                        <input class="bp-input" id="f-suivi-qualif" type="text" list="liste-qualifications" wire:model="suivi.qualification" maxlength="255" autocomplete="off">
                        <datalist id="liste-qualifications">@foreach ($qualifications as $q) <option value="{{ $q }}"></option> @endforeach</datalist>
                        @error('suivi.qualification') <p class="bp-error">{{ $message }}</p> @enderror
                    </div>
                </div>
                <div class="bp-field">
                    <label class="bp-label" for="f-suivi-action">Action menée</label>
                    <textarea class="bp-input" id="f-suivi-action" rows="3" wire:model="suivi.actionMenee" maxlength="{{ \App\Actions\Suivi\AjouterSuivi::TEXTE_MAX }}" @error('suivi.actionMenee') aria-invalid="true" aria-describedby="f-suivi-action-err" @enderror></textarea>
                    @error('suivi.actionMenee') <p class="bp-error" id="f-suivi-action-err">{{ $message }}</p> @enderror
                </div>
                <div class="bp-field">
                    <label class="bp-label" for="f-suivi-obs">Suivi et observations</label>
                    <textarea class="bp-input" id="f-suivi-obs" rows="3" wire:model="suivi.observations" maxlength="{{ \App\Actions\Suivi\AjouterSuivi::TEXTE_MAX }}" @error('suivi.observations') aria-invalid="true" aria-describedby="f-suivi-obs-err" @enderror></textarea>
                    @error('suivi.observations') <p class="bp-error" id="f-suivi-obs-err">{{ $message }}</p> @enderror
                </div>
                @if (! $consentementActif)
                    <fieldset class="bp-field bp-fieldset">
                        <legend class="bp-label">Justification : pas de consentement actif <span class="bp-req">(obligatoire)</span></legend>
                        <p class="bp-hint">Cette exception est signalée aux administrateurs. N'indiquez aucun nom ni détail personnel.</p>
                        <label class="bp-label" for="f-derog-motif">Motif</label>
                        <select class="bp-input" id="f-derog-motif" wire:model="suivi.derogMotif" @error('suivi.derogMotif') aria-invalid="true" @enderror>
                            <option value="">Choisir un motif</option>
                            @foreach ($motifsSansConsentement as $m) <option value="{{ $m->id }}">{{ $m->libelle }}</option> @endforeach
                        </select>
                        <label class="bp-label mt-2" for="f-derog-com">Commentaire (au moins {{ \App\Actions\Cas\JustifierSansConsentement::COMMENTAIRE_MIN }} caractères)</label>
                        <textarea class="bp-input" id="f-derog-com" rows="2" wire:model="suivi.derogCommentaire" maxlength="{{ \App\Actions\Cas\JustifierSansConsentement::COMMENTAIRE_MAX }}" @error('suivi.derogCommentaire') aria-invalid="true" @enderror></textarea>
                        @error('suivi.derogCommentaire') <p class="bp-error">{{ $message }}</p> @enderror
                    </fieldset>
                @endif
                @if (! $rectifieUlid && count($statutsSuivi ?? []) > 0)
                    <div class="bp-field">
                        <label class="bp-label" for="f-suivi-statut">Nouveau statut (facultatif)</label>
                        <select class="bp-input" id="f-suivi-statut" wire:model="suivi.nouveauStatut">
                            <option value="">Ne pas changer ({{ $cas->statut->libelle() }})</option>
                            @foreach ($statutsSuivi as $st) <option value="{{ $st->value }}">{{ $st->libelle() }}</option> @endforeach
                        </select>
                        @error('suivi.nouveauStatut') <p class="bp-error">{{ $message }}</p> @enderror
                    </div>
                @endif
                <div class="bp-dialog-actions">
                    <button type="button" class="bp-btn bp-btn-secondary" wire:click="fermerSuivi">Annuler</button>
                    <button type="submit" class="bp-btn bp-btn-primary" wire:loading.attr="disabled" wire:target="enregistrerSuivi">Enregistrer le suivi</button>
                </div>
            </form>
        </x-ui.modal>
    @endif

    @if ($dialogueSignalement)
        <x-ui.modal id="dlg-signalement" titre="Signalement effectué" decrit="Simple trace : date, autorité saisie et référence. Aucun nom de personne.">
            <form wire:submit="enregistrerSignalement" novalidate>
                <x-ui.lw-field name="sigDate" label="Date du signalement" type="date" required max="{{ now()->format('Y-m-d') }}" />
                <x-ui.lw-field name="sigAutorite" label="Autorité saisie" required maxlength="150" autocomplete="off" />
                <x-ui.lw-field name="sigReference" label="Référence (facultative)" maxlength="100" autocomplete="off" />
                <div class="bp-dialog-actions">
                    <button type="button" class="bp-btn bp-btn-secondary" wire:click="fermerSignalement">Annuler</button>
                    <button type="submit" class="bp-btn bp-btn-primary" wire:loading.attr="disabled">Enregistrer</button>
                </div>
            </form>
        </x-ui.modal>
    @endif
</div>
