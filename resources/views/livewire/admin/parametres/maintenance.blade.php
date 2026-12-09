@php use App\Support\Confirmation as C; @endphp
<div class="bp-card bp-card-app" id="panneau-maintenance" role="tabpanel" aria-labelledby="tab-maintenance">
    <h2 class="mb-4">État du système</h2>
    <dl class="recap">
        <div><dt>Application</dt><dd>version {{ $versionApp }} ({{ $environnement }})</dd></div>
        @foreach ($versions as $nom => $v) <div><dt>{{ $nom }}</dt><dd>{{ $v }}</dd></div> @endforeach
        <div><dt>Sauvegardes</dt><dd>@if ($sauvegarde) Dernière sauvegarde de l'application : {{ $sauvegarde->translatedFormat('j F Y, H\hi') }} @else Aucune sauvegarde suivie par l'application : vérifiez les sauvegardes de l'hébergeur (voir la procédure de déploiement). @endif</dd></div>
        <div><dt>File de tâches</dt><dd>Transport « {{ $file['pilote'] }} » : {{ $file['attente'] }} en attente, {{ $file['echecs'] }} en échec</dd></div>
        <div><dt>Mode maintenance</dt><dd>@if ($active) <span class="bp-badge bp-badge-compte-suspendu"><span aria-hidden="true">!</span>Activé</span> @else <span class="bp-badge bp-badge-clos"><span aria-hidden="true">✓</span>Désactivé</span> @endif</dd></div>
    </dl>
    @if ($peutModifier)
        <div class="row-actions">
            @if ($active)
                <x-ui.confirm-btn class="bp-btn bp-btn-primary" :config="C::fenetre('Désactiver la maintenance ?', 'Le site redevient accessible à tous.', 'Désactiver', 'desactiver')">Désactiver la maintenance</x-ui.confirm-btn>
            @else
                <x-ui.confirm-btn class="bp-btn bp-btn-danger" :config="C::fenetre('Activer la maintenance ?', 'Tous les utilisateurs sauf vous verront la page « Maintenance » (503). Confirmez avec votre mot de passe.', 'Activer la maintenance', 'activer', [], true, [C::motDePasse(), C::comprends()])">Activer la maintenance</x-ui.confirm-btn>
            @endif
        </div>
    @endif
</div>
