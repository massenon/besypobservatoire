<div>
    <x-ui.page-header :titre="$pair->nomComplet()" sousTitre="Fiche du pair éducateur : coordonnées, dossiers rattachés et historique des actions.">
        <x-slot:actions>
            @can('update', $pair)
                <a class="bp-btn bp-btn-secondary" href="{{ route('admin.pairs.modifier', $pair->ulid) }}" wire:navigate>Modifier</a>
            @endcan
            @can('reaffecter', $pair)
                <button type="button" class="bp-btn bp-btn-secondary" wire:click="demander('reaffecter')">Réaffecter les dossiers</button>
            @endcan
        </x-slot:actions>
    </x-ui.page-header>

    <p class="mb-4"><x-ui.statut-compte :statut="$pair->statut" /> @if ($pair->invitationEnAttente()) <span class="bp-hint">Invitation envoyée, pas encore acceptée.</span> @endif</p>

    <section aria-labelledby="fiche-kpi">
        <h2 id="fiche-kpi" class="sr-only">Résumé</h2>
        <div class="kpi-grid mb-6">
            <div class="kpi"><span class="kpi-title">Personnes accompagnées</span><span class="kpi-value">{{ $compteurs['victimes'] }}</span></div>
            <div class="kpi"><span class="kpi-title">Cas ouverts</span><span class="kpi-value">{{ $compteurs['cas_ouverts'] }}</span></div>
            <div class="kpi"><span class="kpi-title">Cas au total</span><span class="kpi-value">{{ $compteurs['cas_total'] }}</span></div>
            <div class="kpi"><span class="kpi-title">Dernière activité</span><span class="kpi-value kpi-small">{{ $pair->last_seen_at?->translatedFormat('j M Y') ?? 'Jamais' }}</span></div>
        </div>
    </section>

    <div class="tabs" role="tablist" aria-label="Sections de la fiche">
        @foreach (['profil' => 'Profil', 'victimes' => 'Victimes', 'cas' => 'Cas', 'activite' => 'Activité'] as $cle => $libelle)
            <button type="button" class="tab-btn" role="tab" id="tab-{{ $cle }}" aria-controls="panneau" aria-selected="{{ $onglet === $cle ? 'true' : 'false' }}" wire:click="choisirOnglet('{{ $cle }}')">{{ $libelle }}</button>
        @endforeach
    </div>

    <div id="panneau" role="tabpanel" aria-labelledby="tab-{{ $onglet }}" tabindex="0">
        <div wire:loading.delay.short class="bp-hint" role="status">Chargement…</div>

        @if ($onglet === 'profil')
            @if ($demande)
                <div class="bp-alert bp-alert-info">Ce compte provient d'une demande d'inscription à traiter. <a href="{{ route('admin.demandes.index') }}" wire:navigate>Ouvrir les demandes d'inscription</a> pour l'approuver ou la refuser.</div>
            @endif
            <div class="bp-card bp-card-app">
                <h2 class="mb-4">Identité et coordonnées</h2>
                <dl class="recap">
                    <div><dt>Nom</dt><dd>{{ $pair->nomComplet() }}</dd></div>
                    <div><dt>Sexe</dt><dd>{{ $pair->genre->libelle() }}</dd></div>
                    <div><dt>E-mail</dt><dd>{{ $pair->email }}@if ($pair->email_verified_at) <span class="bp-hint">(vérifié)</span>@endif</dd></div>
                    <div><dt>Téléphone</dt><dd>{{ $pair->telephone ?? '—' }}</dd></div>
                    <div><dt>Lieu</dt><dd>{{ $pair->ville ?? '—' }}, {{ $pair->pays ?? '—' }}</dd></div>
                    <div><dt>Adresse</dt><dd>{{ $pair->adresse ?: '—' }}</dd></div>
                </dl>
                <h2 class="mb-4">Sécurité et habilitations</h2>
                <dl class="recap">
                    <div><dt>Double authentification</dt><dd>{{ $pair->aDoubleFacteur() ? 'Activée' : 'Non activée' }}</dd></div>
                    <div><dt>Dernière connexion</dt><dd>{{ $pair->last_seen_at?->translatedFormat('j F Y à H\hi') ?? 'Jamais connecté' }}</dd></div>
                    <div><dt>Charte acceptée</dt><dd>{{ $pair->engagement_accepte_le?->translatedFormat('j F Y') ?? 'Pas encore' }}@if ($pair->engagement_version) <span class="bp-hint">(version {{ $pair->engagement_version }})</span>@endif</dd></div>
                    <div><dt>Dossiers de mineurs</dt><dd>@if ($pair->formation_mineurs_validee_le) Formation attestée le {{ $pair->formation_mineurs_validee_le->translatedFormat('j F Y') }} @else Accès refusé : formation non attestée @endif</dd></div>
                </dl>
                <div class="row-actions">
                    @can('renvoyerInvitation', $pair)
                        <button type="button" class="bp-btn bp-btn-secondary bp-btn-sm" wire:click="renvoyerInvitation" wire:loading.attr="disabled">Renvoyer l'invitation</button>
                    @endcan
                    @can('suspendre', $pair)
                        <button type="button" class="bp-btn bp-btn-secondary bp-btn-sm" wire:click="demander('suspendre')">Suspendre</button>
                    @endcan
                    @can('reactiver', $pair)
                        <button type="button" class="bp-btn bp-btn-primary bp-btn-sm" wire:click="demander('reactiver')">Réactiver</button>
                    @endcan
                    @can('restaurer', $pair)
                        <button type="button" class="bp-btn bp-btn-primary bp-btn-sm" wire:click="demander('restaurer')">Restaurer le compte</button>
                    @endcan
                    @can('reinitialiserDoubleFacteur', $pair)
                        <button type="button" class="bp-btn bp-btn-secondary bp-btn-sm" wire:click="demander('reinitialiser-2fa')">Réinitialiser la 2FA</button>
                    @endcan
                    @can('gererFormation', $pair)
                        @if ($pair->formation_mineurs_validee_le)
                            <button type="button" class="bp-btn bp-btn-secondary bp-btn-sm" wire:click="demander('retirer-formation')">Retirer la formation « mineurs »</button>
                        @else
                            <button type="button" class="bp-btn bp-btn-secondary bp-btn-sm" wire:click="demander('valider-formation')">Attester la formation « mineurs »</button>
                        @endif
                    @endcan
                    @can('archiver', $pair)
                        <button type="button" class="bp-btn bp-btn-danger bp-btn-sm" wire:click="demander('archiver')">Archiver</button>
                    @endcan
                </div>
            </div>
        @elseif ($onglet === 'victimes')
            @if ($victimes->isEmpty())
                <div class="bp-card bp-card-app" role="status"><h2>Aucune personne accompagnée</h2><p class="bp-hint">Ce pair n'est référent d'aucune personne pour le moment.</p></div>
            @else
                <div class="table-wrap">
                    <table class="bp-table bp-table-stack">
                        <caption class="sr-only">Personnes accompagnées par ce pair (codes anonymes)</caption>
                        <thead><tr><th scope="col">Code</th><th scope="col">Tranche d'âge</th><th scope="col">Cas</th><th scope="col">Consentement</th><th scope="col">Créée le</th></tr></thead>
                        <tbody>
                            @foreach ($victimes as $v)
                                <tr wire:key="v-{{ $v->ulid }}">
                                    <td data-label="Code"><strong>{{ $v->code }}</strong></td>
                                    <td data-label="Tranche d'âge">{{ $v->tranche_age->libelle() }}</td>
                                    <td data-label="Cas">{{ $v->cas_count }}</td>
                                    <td data-label="Consentement">{{ $v->consentement_actif ? 'Actif' : 'Absent' }}</td>
                                    <td data-label="Créée le">{{ $v->created_at?->translatedFormat('j M Y') }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <x-ui.pagination :pager="$victimes" />
            @endif
        @elseif ($onglet === 'cas')
            <div class="toolbar">
                <div class="bp-field">
                    <label class="bp-label" for="fiche-statut-cas">Statut du cas</label>
                    <select class="bp-input" id="fiche-statut-cas" wire:model.live="filtreCas">
                        <option value="">Tous les statuts</option>
                        @foreach (\App\Domain\Enums\StatutCas::cases() as $s) <option value="{{ $s->value }}">{{ $s->libelle() }}</option> @endforeach
                    </select>
                </div>
            </div>
            @if ($cas->isEmpty())
                <div class="bp-card bp-card-app" role="status"><h2>Aucun cas</h2><p class="bp-hint">{{ $filtreCas !== '' ? 'Modifiez ou réinitialisez le filtre.' : 'Ce pair n\'est responsable d\'aucun cas.' }}</p></div>
            @else
                <div class="table-wrap">
                    <table class="bp-table bp-table-stack">
                        <caption class="sr-only">Cas dont ce pair est responsable</caption>
                        <thead><tr><th scope="col">Numéro</th><th scope="col">Catégorie</th><th scope="col">Statut</th><th scope="col">Priorité</th><th scope="col">Ouvert le</th></tr></thead>
                        <tbody>
                            @foreach ($cas as $c)
                                <tr wire:key="c-{{ $c->ulid }}">
                                    <td data-label="Numéro"><strong>{{ $c->numero }}</strong></td>
                                    <td data-label="Catégorie">{{ $c->categorie?->libelle ?? '—' }}</td>
                                    <td data-label="Statut"><span class="bp-badge bp-badge-{{ $c->statut->value }}">{{ $c->statut->libelle() }}</span></td>
                                    <td data-label="Priorité">{{ $c->priorite->libelle() }}</td>
                                    <td data-label="Ouvert le">{{ $c->ouvert_le?->translatedFormat('j M Y') }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <x-ui.pagination :pager="$cas" />
            @endif
        @else
            @if ($activites->isEmpty())
                <div class="bp-card bp-card-app" role="status"><h2>Aucune activité enregistrée</h2></div>
            @else
                <div class="table-wrap">
                    <table class="bp-table bp-table-stack">
                        <caption class="sr-only">Journal des actions concernant ce pair</caption>
                        <thead><tr><th scope="col">Date</th><th scope="col">Événement</th><th scope="col">Par</th><th scope="col">Réseau</th></tr></thead>
                        <tbody>
                            @foreach ($activites as $a)
                                <tr wire:key="a-{{ $a->id }}">
                                    <td data-label="Date"><time datetime="{{ $a->created_at?->toIso8601String() }}">{{ $a->created_at?->translatedFormat('j M Y, H\hi') }}</time></td>
                                    <td data-label="Événement">{{ $evenements[$a->event] ?? $a->event ?? $a->description }}</td>
                                    <td data-label="Par">{{ $a->causer instanceof \App\Models\User ? ($a->causer->is($pair) ? 'Lui-même / elle-même' : $a->causer->nomComplet()) : 'Système' }}</td>
                                    <td data-label="Réseau">{{ $a->ip ?? '—' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <x-ui.pagination :pager="$activites" />
            @endif
        @endif
    </div>

    @if ($action !== '')
        @php($nom = $pair->nomComplet())
        @switch($action)
            @case('suspendre')
            @case('archiver')
                <x-ui.modal id="dlg-pair-action" :titre="($action === 'suspendre' ? 'Suspendre le compte de ' : 'Archiver le compte de ').$nom"
                    :decrit="$action === 'suspendre' ? 'La personne est déconnectée immédiatement et ne peut plus se connecter. Ses dossiers restent rattachés ; vous pourrez réactiver le compte.' : 'Le compte est conservé mais ne peut plus se connecter. L\'archivage est refusé tant que des cas non clos ou des personnes accompagnées restent rattachés : réaffectez-les d\'abord.'">
                    <form wire:submit="confirmer" novalidate>
                        <div class="bp-field">
                            <label class="bp-label" for="f-motif">Motif <span class="bp-req">(facultatif, réservé au journal)</span></label>
                            <textarea class="bp-input" id="f-motif" wire:model="motif" maxlength="255" autofocus @error('motif') aria-invalid="true" aria-describedby="f-motif-err" @enderror></textarea>
                            @error('motif') <p class="bp-error" id="f-motif-err">{{ $message }}</p> @enderror
                        </div>
                        <div class="bp-dialog-actions">
                            <button type="button" class="bp-btn bp-btn-secondary" wire:click="annuler">Annuler</button>
                            <button type="submit" class="bp-btn bp-btn-danger" wire:loading.attr="disabled">{{ $action === 'suspendre' ? 'Suspendre' : 'Archiver' }}</button>
                        </div>
                    </form>
                </x-ui.modal>
                @break
            @case('reaffecter')
                <x-ui.modal id="dlg-pair-action" :titre="'Réaffecter les dossiers de '.$nom" decrit="Toutes les personnes accompagnées et tous les cas de ce pair passent au pair choisi, en une seule opération journalisée.">
                    <form wire:submit="confirmer" novalidate>
                        <p class="bp-alert bp-alert-info" role="status">Éléments transférés : <strong>{{ $compteurs['victimes'] }}</strong> personne(s) accompagnée(s) et <strong>{{ $compteurs['cas_total'] }}</strong> cas.</p>
                        <div class="bp-field">
                            <label class="bp-label" for="f-cible">Pair qui reçoit les dossiers <span class="bp-req">(obligatoire)</span></label>
                            <select class="bp-input" id="f-cible" wire:model="cible" required aria-required="true" autofocus @error('cible') aria-invalid="true" aria-describedby="f-cible-err" @enderror>
                                <option value="">Choisir un pair actif</option>
                                @foreach ($cibles as $c) <option value="{{ $c->ulid }}">{{ $c->nomComplet() }}@if ($c->ville) ({{ $c->ville }})@endif</option> @endforeach
                            </select>
                            @error('cible') <p class="bp-error" id="f-cible-err">{{ $message }}</p> @enderror
                        </div>
                        <div class="bp-dialog-actions">
                            <button type="button" class="bp-btn bp-btn-secondary" wire:click="annuler">Annuler</button>
                            <button type="submit" class="bp-btn bp-btn-primary" wire:loading.attr="disabled">Réaffecter</button>
                        </div>
                    </form>
                </x-ui.modal>
                @break
            @case('reinitialiser-2fa')
                <x-ui.modal id="dlg-pair-action" :titre="'Réinitialiser la 2FA de '.$nom" decrit="Utile si la personne a perdu son appareil. Elle est déconnectée et devra reconfigurer la double authentification. Confirmez avec votre mot de passe.">
                    <form wire:submit="confirmer" novalidate>
                        <div class="bp-field">
                            <label class="bp-label" for="f-mdp">Votre mot de passe <span class="bp-req">(obligatoire)</span></label>
                            <input class="bp-input" id="f-mdp" type="password" wire:model="motDePasse" autocomplete="current-password" required aria-required="true" autofocus @error('motDePasse') aria-invalid="true" aria-describedby="f-mdp-err" @enderror>
                            @error('motDePasse') <p class="bp-error" id="f-mdp-err">{{ $message }}</p> @enderror
                        </div>
                        <div class="bp-dialog-actions">
                            <button type="button" class="bp-btn bp-btn-secondary" wire:click="annuler">Annuler</button>
                            <button type="submit" class="bp-btn bp-btn-danger" wire:loading.attr="disabled">Réinitialiser</button>
                        </div>
                    </form>
                </x-ui.modal>
                @break
            @default
                @php($textes = [
                    'reactiver' => ['Réactiver le compte de ', 'La personne pourra de nouveau se connecter.', 'Réactiver'],
                    'restaurer' => ['Restaurer le compte de ', 'Le compte archivé redevient actif : la personne pourra se connecter.', 'Restaurer'],
                    'valider-formation' => ['Attester la formation « mineurs » de ', 'La personne pourra consulter les dossiers de mineurs dont elle est référente. Confirmez qu\'elle a suivi la formation.', 'Attester la formation'],
                    'retirer-formation' => ['Retirer la formation « mineurs » de ', 'La personne n\'aura plus accès aux dossiers de mineurs.', 'Retirer l\'accès'],
                ])
                <x-ui.modal id="dlg-pair-action" :titre="$textes[$action][0].$nom" :decrit="$textes[$action][1]">
                    <form wire:submit="confirmer">
                        <div class="bp-dialog-actions">
                            <button type="button" class="bp-btn bp-btn-secondary" wire:click="annuler" autofocus>Annuler</button>
                            <button type="submit" class="bp-btn bp-btn-primary" wire:loading.attr="disabled">{{ $textes[$action][2] }}</button>
                        </div>
                    </form>
                </x-ui.modal>
        @endswitch
    @endif
</div>
