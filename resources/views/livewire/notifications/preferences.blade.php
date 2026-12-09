<div class="form-page">
    <x-ui.page-header titre="Préférences de notification" sousTitre="Choisissez comment être prévenu. Les alertes de sécurité restent toujours actives.">
        <x-slot:actions>
            <a class="bp-btn bp-btn-secondary" href="{{ route('notifications.index') }}" wire:navigate>Retour aux notifications</a>
        </x-slot:actions>
    </x-ui.page-header>

    <section aria-labelledby="pref-titre">
        <h2 id="pref-titre" class="sr-only">Événements</h2>
        <form wire:submit="enregistrer" novalidate>
            <div class="table-wrap">
                <table class="bp-table bp-table-stack">
                    <caption class="sr-only">Canaux de notification par événement</caption>
                    <thead><tr><th scope="col">Événement</th><th scope="col">Dans l'application</th><th scope="col">Par e-mail</th></tr></thead>
                    <tbody>
                        @foreach ($definitions as $code => $d)
                            <tr wire:key="pref-{{ $code }}">
                                <th scope="row" data-label="Événement"><span class="pair-nom">{{ $d['libelle'] }}</span><span class="bp-hint">{{ $d['aide'] }}</span></th>
                                @foreach (['base' => 'Dans l\'application', 'mail' => 'Par e-mail'] as $canal => $titreCanal)
                                    <td data-label="{{ $titreCanal }}">
                                        @if (! in_array($canal, $d['canaux'], true))
                                            <span class="bp-hint">Non proposé</span>
                                        @elseif ($d['obligatoire'])
                                            <span class="bp-badge bp-badge-compte-actif"><span aria-hidden="true">✓</span>Toujours actif</span>
                                        @else
                                            <label class="bp-check bp-switch">
                                                <input type="checkbox" role="switch" wire:model="choix.{{ \App\Livewire\Notifications\Preferences::cle($code) }}.{{ $canal }}" id="pref-{{ \App\Livewire\Notifications\Preferences::cle($code) }}-{{ $canal }}">
                                                <span>{{ $titreCanal }}<span class="sr-only"> pour « {{ $d['libelle'] }} »</span></span>
                                            </label>
                                        @endif
                                    </td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <p class="bp-hint mt-3">Les messages de compte (invitation, vérification de l'adresse, réinitialisation du mot de passe, changement de statut) sont toujours envoyés.</p>
            <div class="form-actions">
                <button type="submit" class="bp-btn bp-btn-primary" wire:loading.attr="disabled" wire:target="enregistrer">Enregistrer</button>
            </div>
        </form>
    </section>
</div>
