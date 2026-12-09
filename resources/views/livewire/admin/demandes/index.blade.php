<div>
    <div class="page-header">
        <h1>Demandes d'inscription</h1>
        <p class="bp-hint">Les pairs éducateurs qui se sont inscrits n'ont aucun accès tant que vous ne les avez pas approuvés.</p>
    </div>

    <div class="kpi-grid mb-6">
        <button type="button" class="kpi kpi-btn" wire:click="filtrer('en_attente')">
            <span class="kpi-title">À traiter</span>
            <span class="kpi-value">{{ $compteurs['en_attente'] }}</span>
        </button>
        <div class="kpi">
            <span class="kpi-title">Approuvées (30 jours)</span>
            <span class="kpi-value">{{ $compteurs['approuvees'] }}</span>
        </div>
        <div class="kpi">
            <span class="kpi-title">Refusées (30 jours)</span>
            <span class="kpi-value">{{ $compteurs['refusees'] }}</span>
        </div>
    </div>

    <div class="tabs" role="group" aria-label="Filtrer les demandes">
        @foreach (['en_attente' => 'À traiter', 'traitees' => 'Traitées', 'toutes' => 'Toutes'] as $cle => $libelle)
            <button type="button" class="tab-btn" wire:click="filtrer('{{ $cle }}')" aria-pressed="{{ $filtre === $cle ? 'true' : 'false' }}">{{ $libelle }}</button>
        @endforeach
    </div>

    <div wire:loading.delay.short class="bp-hint" role="status">Chargement…</div>

    @if ($demandes->isEmpty())
        <div class="bp-card bp-card-app" role="status">
            <h2>{{ $filtre === 'en_attente' ? 'Aucune demande à traiter' : 'Aucune demande' }}</h2>
            <p class="bp-hint">{{ $filtre === 'en_attente' ? 'Les nouvelles inscriptions apparaîtront ici dès que leur adresse e-mail sera confirmée.' : 'Aucune demande ne correspond à ce filtre.' }}</p>
        </div>
    @else
        <ul class="cards-list" aria-label="Demandes d'inscription">
            @foreach ($demandes as $demande)
                @php($u = $demande->user)
                <li class="bp-card bp-card-app demande" wire:key="demande-{{ $u->ulid }}">
                    <div class="demande-info">
                        <h2 class="demande-nom">{{ $u->nomComplet() }}</h2>
                        <p class="demande-meta">{{ $u->email }}@if ($u->telephone) · {{ $u->telephone }}@endif</p>
                        <p class="demande-meta">{{ $u->ville }}, {{ $u->pays }} · demande du <time datetime="{{ $demande->created_at?->toIso8601String() }}">{{ $demande->created_at?->translatedFormat('j F Y à H\hi') }}</time></p>
                        <p class="demande-badges">
                            <span class="bp-badge bp-badge-{{ $demande->decision->value }}">{{ $demande->decision->libelle() }}</span>
                            @if ($u->email_verified_at)
                                <span class="bp-badge bp-badge-clos">E-mail vérifié</span>
                            @else
                                <span class="bp-badge bp-badge-transmis">E-mail non vérifié</span>
                            @endif
                        </p>
                        @if ($demande->decision !== \App\Domain\Enums\DecisionDemande::EnAttente)
                            <p class="demande-meta">
                                Décision de {{ $demande->decideur?->nomComplet() ?? 'un administrateur' }}@if ($demande->decide_le), le {{ $demande->decide_le->translatedFormat('j F Y') }}@endif.
                                @if ($demande->motif_refus) Motif : {{ $demande->motif_refus }} @endif
                            </p>
                        @endif
                    </div>
                    @can('traiter', $demande)
                        <div class="row-actions">
                            <x-ui.confirm-btn class="bp-btn bp-btn-primary bp-btn-sm" :config="\App\Support\Confirmation::fenetre('Approuver la demande de '.$u->nomComplet().' ?', 'Le compte devient actif et la personne reçoit un e-mail. Elle aura accès à ses propres dossiers uniquement.', 'Approuver', 'executer', [$u->ulid, 'approuver'])" :disabled="! $u->email_verified_at" :aria-describedby="$u->email_verified_at ? null : 'aide-'.$u->ulid">Approuver</x-ui.confirm-btn>
                            <x-ui.confirm-btn class="bp-btn bp-btn-secondary bp-btn-sm" :config="\App\Support\Confirmation::fenetre('Refuser la demande de '.$u->nomComplet().' ?', 'Le motif est communiqué à la personne par e-mail. Vous pourrez la réautoriser plus tard depuis la liste des demandes traitées.', 'Refuser la demande', 'executer', [$u->ulid, 'refuser'], true, [\App\Support\Confirmation::zone('motif', 'Motif du refus', true)])">Refuser</x-ui.confirm-btn>
                        </div>
                        @if (! $u->email_verified_at)
                            <p class="bp-hint demande-aide" id="aide-{{ $u->ulid }}">Approbation possible une fois l'adresse e-mail confirmée.</p>
                        @endif
                    @endcan
                    @can('reautoriser', $demande)
                        <div class="row-actions">
                            <x-ui.confirm-btn class="bp-btn bp-btn-secondary bp-btn-sm" :config="\App\Support\Confirmation::fenetre('Réautoriser la demande de '.$u->nomComplet().' ?', 'La demande et le compte repassent en attente : la personne n\'a toujours aucun accès tant qu\'une nouvelle décision n\'est pas prise.', 'Réautoriser', 'reautoriserConfirmee', [$u->ulid])">Réautoriser la demande</x-ui.confirm-btn>
                        </div>
                    @endcan
                </li>
            @endforeach
        </ul>

        @if ($demandes->hasPages())
            <nav class="pager" aria-label="Pagination">
                <button type="button" class="bp-btn bp-btn-secondary bp-btn-sm" wire:click="previousPage" @disabled($demandes->onFirstPage())>Précédent</button>
                <span>Page {{ $demandes->currentPage() }} sur {{ $demandes->lastPage() }}</span>
                <button type="button" class="bp-btn bp-btn-secondary bp-btn-sm" wire:click="nextPage" @disabled(! $demandes->hasMorePages())>Suivant</button>
            </nav>
        @endif
    @endif

</div>
