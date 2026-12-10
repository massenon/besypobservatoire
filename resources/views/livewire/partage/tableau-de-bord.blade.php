@php
    $graphique = $i->mois;
    $aDesCasParMois = $graphique !== null && array_sum($graphique['valeurs']) > 0;
    $total = max(1, $i->totalCas());
@endphp
<div>
    <div class="page-header page-header-row">
        <div>
            <h1>Bonjour {{ $user->prenom }}</h1>
            <p class="bp-hint">{{ $user->libelleRole() }} · indicateurs calculés le {{ $i->calculeLe->format('d/m/Y à H:i') }}</p>
        </div>
        <div class="row-actions">
            @if ($estAdmin)
                @can('pairs.creer') <a class="bp-btn bp-btn-primary" href="{{ route('admin.pairs.creer') }}" wire:navigate>Nouveau pair</a> @endcan
                @can('cas.creer') <a class="bp-btn bp-btn-secondary" href="{{ route('admin.cas.creer') }}" wire:navigate>Déclarer un cas</a> @endcan
                @can('rapports.voir') <a class="bp-btn bp-btn-secondary" href="{{ route('admin.rapports.index') }}" wire:navigate>Rapports</a> @endcan
            @else
                @can('cas.creer') <a class="bp-btn bp-btn-primary" href="{{ route('pair.cas.creer') }}" wire:navigate data-testid="declarer-cas">Déclarer un cas</a> @endcan
                @can('victimes.creer') <a class="bp-btn bp-btn-secondary" href="{{ route('pair.victimes.creer') }}" wire:navigate>Ajouter une personne</a> @endcan
            @endif
            <button type="button" class="bp-btn bp-btn-ghost" wire:click="actualiser" wire:loading.attr="disabled" data-testid="actualiser">Actualiser</button>
        </div>
    </div>

    @if ($user->doitActiverDoubleFacteur())
        <div class="bp-alert bp-alert-danger" role="alert">La double authentification est obligatoire pour votre rôle. <a href="{{ route('profil.securite') }}" wire:navigate>L'activer maintenant</a></div>
    @endif

    <section aria-labelledby="dsh-kpi" data-testid="kpi">
        <h2 id="dsh-kpi" class="sr-only">Indicateurs clés</h2>
        <div class="kpi-grid">
            @can('victimes.voir')
                <a class="kpi" href="{{ route($zone.'.victimes.index') }}" wire:navigate data-kpi="victimes">
                    <span class="kpi-title">{{ $estAdmin ? 'Personnes accompagnées' : 'Mes personnes accompagnées' }}</span>
                    <span class="kpi-value">{{ number_format($i->victimes, 0, ',', ' ') }}</span>
                </a>
            @endcan
            @can('cas.voir')
                <a class="kpi" href="{{ route($zone.'.cas.index', ['statut' => 'ouvert']) }}" wire:navigate data-kpi="cas-ouverts">
                    <span class="kpi-title">{{ $estAdmin ? 'Cas ouverts' : 'Mes cas ouverts' }}</span>
                    <span class="kpi-value">{{ number_format($i->cas('ouvert'), 0, ',', ' ') }}</span>
                </a>
                <a class="kpi" href="{{ route($zone.'.cas.index', ['statut' => 'en_cours']) }}" wire:navigate data-kpi="cas-en-cours">
                    <span class="kpi-title">{{ $estAdmin ? 'Cas en cours' : 'Mes cas en cours' }}</span>
                    <span class="kpi-value">{{ number_format($i->cas('en_cours'), 0, ',', ' ') }}</span>
                </a>
                @if ($estAdmin)
                    <a class="kpi" href="{{ route($zone.'.cas.index', ['statut' => 'clos']) }}" wire:navigate data-kpi="cas-clos">
                        <span class="kpi-title">Cas clos</span>
                        <span class="kpi-value">{{ number_format($i->cas('clos'), 0, ',', ' ') }}</span>
                        <span class="bp-hint">dont {{ number_format($i->closCeMois, 0, ',', ' ') }} ce mois-ci</span>
                    </a>
                @else
                    <div class="kpi" data-kpi="suivis-mois">
                        <span class="kpi-title">Suivis ce mois-ci</span>
                        <span class="kpi-value">{{ number_format($i->suivisCeMois, 0, ',', ' ') }}</span>
                    </div>
                @endif
                <a class="kpi" href="{{ route($zone.'.cas.index', ['sans_suivi' => $i->seuilRelanceJours]) }}" wire:navigate data-kpi="a-relancer">
                    <span class="kpi-title">{{ $estAdmin ? 'Cas à relancer' : 'Mes cas à relancer' }}</span>
                    <span class="kpi-value">{{ number_format($i->aRelancerTotal, 0, ',', ' ') }}</span>
                    <span class="bp-hint">sans activité depuis {{ $i->seuilRelanceJours }} jours</span>
                </a>
            @endcan
            @if ($estAdmin)
                @can('pairs.voir')
                    <a class="kpi" href="{{ route('admin.pairs.index', ['statut' => 'actif']) }}" wire:navigate data-kpi="pairs-actifs">
                        <span class="kpi-title">Pairs actifs</span>
                        <span class="kpi-value">{{ number_format($i->pairsActifs, 0, ',', ' ') }}</span>
                    </a>
                @endcan
                @can('pairs.approuver')
                    <a class="kpi" href="{{ route('admin.demandes.index') }}" wire:navigate data-kpi="demandes">
                        <span class="kpi-title">Demandes d'inscription à traiter</span>
                        <span class="kpi-value">{{ number_format($i->demandesEnAttente, 0, ',', ' ') }}</span>
                    </a>
                @endcan
            @endif
            @can('chat.voir')
                <a class="kpi" href="{{ route('messages.index') }}" wire:navigate data-kpi="messages">
                    <span class="kpi-title">Messages non lus</span>
                    <span class="kpi-value">{{ number_format($i->messagesNonLus, 0, ',', ' ') }}</span>
                </a>
            @endcan
        </div>
    </section>

    <section class="mt-6" aria-labelledby="dsh-alertes" data-testid="alertes">
        <h2 id="dsh-alertes">À surveiller</h2>
        @php($rien = true)
        @if ($i->aRelancerTotal > 0)
            @php($rien = false)
            <div class="bp-alert bp-alert-warning" role="status" data-alerte="sans-suivi">
                <div>
                    <strong>{{ $i->aRelancerTotal }} {{ $i->aRelancerTotal > 1 ? 'cas n\'ont' : 'cas n\'a' }} pas d'activité depuis {{ $i->seuilRelanceJours }} jours ou plus.</strong>
                    <ul class="dsh-liste">
                        @foreach ($i->casARelancer as $c)
                            <li>
                                <a class="pair-nom" href="{{ route($zone.'.cas.show', $c['ulid']) }}" wire:navigate>{{ $c['numero'] }}</a>
                                <x-ui.statut-cas :statut="\App\Domain\Enums\StatutCas::from($c['statut'])" />
                                <span class="bp-hint">{{ $c['jours'] }} jours sans activité</span>
                            </li>
                        @endforeach
                    </ul>
                    @if ($i->aRelancerTotal > count($i->casARelancer))
                        <a href="{{ route($zone.'.cas.index', ['sans_suivi' => $i->seuilRelanceJours]) }}" wire:navigate>Voir les {{ $i->aRelancerTotal }} cas</a>
                    @endif
                </div>
            </div>
        @endif
        @if ($estAdmin && $i->demandesDroitsEchues > 0)
            @php($rien = false)
            <div class="bp-alert bp-alert-danger" role="status" data-alerte="droits-echus">{{ $i->demandesDroitsEchues }} {{ $i->demandesDroitsEchues > 1 ? 'demandes d\'exercice de droit ont dépassé' : 'demande d\'exercice de droit a dépassé' }} le délai de réponse de 30 jours.</div>
        @endif
        @if ($estAdmin && $i->demandesDroitsProches > 0)
            @php($rien = false)
            <div class="bp-alert bp-alert-warning" role="status" data-alerte="droits-proches">{{ $i->demandesDroitsProches }} {{ $i->demandesDroitsProches > 1 ? 'demandes d\'exercice de droit arrivent' : 'demande d\'exercice de droit arrive' }} à échéance dans les 7 jours.</div>
        @endif
        @if ($estAdmin && $i->adminsSansDoubleFacteur > 0)
            @php($rien = false)
            <div class="bp-alert bp-alert-danger" role="status" data-alerte="sans-2fa">
                <div>
                    {{ $i->adminsSansDoubleFacteur }} {{ $i->adminsSansDoubleFacteur > 1 ? 'administrateurs actifs n\'ont pas activé' : 'administrateur actif n\'a pas activé' }} la double authentification.
                    @if ($i->adminsSansDoubleFacteurNoms !== [])
                        <span class="bp-hint">{{ implode(', ', $i->adminsSansDoubleFacteurNoms) }}</span>
                    @endif
                </div>
            </div>
        @endif
        @if ($rien)
            <div class="bp-alert bp-alert-success" role="status" data-alerte="rien">Rien à signaler : aucun cas en retard de suivi.</div>
        @endif
    </section>

    @can('cas.voir')
        <div class="dsh-colonnes mt-6">
            <section class="bp-card bp-card-app" aria-labelledby="dsh-statuts">
                <h2 id="dsh-statuts">{{ $estAdmin ? 'Cas par statut' : 'Mes cas par statut' }}</h2>
                <ul class="dsh-statuts" data-testid="statuts">
                    @foreach ($statuts as $s)
                        <li>
                            <a href="{{ route($zone.'.cas.index', ['statut' => $s->value]) }}" wire:navigate data-statut="{{ $s->value }}">
                                <x-ui.statut-cas :statut="$s" />
                                <span class="dsh-barre" aria-hidden="true"><span class="dsh-p-{{ (int) (round($i->cas($s->value) / $total * 20) * 5) }}"></span></span>
                                <span class="dsh-n">{{ number_format($i->cas($s->value), 0, ',', ' ') }}</span>
                            </a>
                        </li>
                    @endforeach
                </ul>
                <p class="bp-hint">Total : {{ number_format($i->totalCas(), 0, ',', ' ') }} {{ $i->totalCas() > 1 ? 'cas' : 'cas' }} (hors corbeille).</p>
            </section>

            @if ($estAdmin)
                <section class="bp-card bp-card-app" aria-labelledby="dsh-mois">
                    <h2 id="dsh-mois">Cas par mois</h2>
                    @if ($aDesCasParMois)
                        <figure class="rap-graphique dsh-graphique" x-data="graphiqueRapport" data-graphique="{{ json_encode($graphique, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) }}" wire:key="graphique-mois-{{ md5(json_encode($graphique)) }}" wire:ignore data-testid="graphique-mois">
                            <div class="rap-canvas"><canvas role="img" aria-label="Graphique : cas déclarés par mois sur les 12 derniers mois. Les mêmes valeurs sont dans le tableau placé sous le graphique."></canvas></div>
                        </figure>
                        <details class="dsh-details">
                            <summary>Voir les valeurs sous forme de tableau</summary>
                            <div class="table-wrap" tabindex="0" role="region" aria-label="Tableau : cas par mois">
                                <table class="bp-table" data-testid="tableau-mois">
                                    <caption class="sr-only">Cas déclarés par mois (date des faits) sur les 12 derniers mois.</caption>
                                    <thead><tr><th scope="col">Mois</th><th scope="col" class="num">Cas</th></tr></thead>
                                    <tbody>
                                        @foreach ($graphique['libelles'] as $k => $libelle)
                                            <tr><th scope="row">{{ $libelle }}</th><td class="num">{{ number_format($graphique['valeurs'][$k], 0, ',', ' ') }}</td></tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </details>
                        <p class="bp-hint">Mois de la date des faits, comme dans les rapports.</p>
                    @else
                        <div role="status"><p><strong>Aucun cas sur les 12 derniers mois.</strong></p><p class="bp-hint">Le graphique apparaît dès qu'un cas est déclaré.</p></div>
                    @endif
                </section>
            @else
                <section class="bp-card bp-card-app" aria-labelledby="dsh-suivis">
                    <h2 id="dsh-suivis">Derniers suivis</h2>
                    @if ($i->derniersSuivis === [])
                        <div role="status"><p><strong>Aucun suivi pour le moment</strong></p><p class="bp-hint">Les suivis que vous ajoutez à vos cas apparaissent ici.</p></div>
                    @else
                        <ul class="dsh-liste" data-testid="derniers-suivis">
                            @foreach ($i->derniersSuivis as $s)
                                <li><a class="pair-nom" href="{{ route('pair.cas.show', $s['ulid']) }}" wire:navigate>{{ $s['numero'] }}</a><span class="bp-hint">{{ $s['date'] }} · {{ $s['auteur'] }}</span></li>
                            @endforeach
                        </ul>
                    @endif
                </section>
            @endif
        </div>

        <section class="bp-card bp-card-app mt-6" aria-labelledby="dsh-derniers">
            <h2 id="dsh-derniers">{{ $estAdmin ? 'Derniers cas' : 'Mes derniers cas' }}</h2>
            @if ($i->derniersCas === [])
                <div role="status">
                    <p><strong>Aucun cas pour le moment</strong></p>
                    <p class="bp-hint">{{ $estAdmin ? 'Les cas déclarés par les pairs apparaissent ici.' : 'Déclarez votre premier cas pour commencer le suivi.' }}</p>
                    @if (! $estAdmin) @can('cas.creer') <a class="bp-btn bp-btn-primary" href="{{ route('pair.cas.creer') }}" wire:navigate>Déclarer un cas</a> @endcan @endif
                </div>
            @else
                <ul class="dsh-liste" data-testid="derniers-cas">
                    @foreach ($i->derniersCas as $c)
                        <li>
                            <a class="pair-nom" href="{{ route($zone.'.cas.show', $c['ulid']) }}" wire:navigate>{{ $c['numero'] }}</a>
                            <x-ui.statut-cas :statut="\App\Domain\Enums\StatutCas::from($c['statut'])" />
                            <span class="bp-hint">{{ $c['categorie'] }} · {{ $c['date'] }}</span>
                        </li>
                    @endforeach
                </ul>
                <a class="lien-cible" href="{{ route($zone.'.cas.index') }}" wire:navigate>Voir tous les cas</a>
            @endif
        </section>
    @endcan

    <div class="kpi-grid mt-6">
        <a class="kpi" href="{{ route('profil.securite') }}" wire:navigate>
            <h2 class="kpi-title">Double authentification</h2>
            <p class="kpi-value">{{ $user->aDoubleFacteur() ? 'Activée' : 'Inactive' }}</p>
        </a>
        <div class="kpi">
            <h2 class="kpi-title">Masquage rapide</h2>
            <p>Bouton « Masquer » ou <kbd>Alt</kbd> + <kbd>Maj</kbd> + <kbd>M</kbd> : l'écran est remplacé par une page neutre et la session est verrouillée.</p>
        </div>
    </div>
</div>
