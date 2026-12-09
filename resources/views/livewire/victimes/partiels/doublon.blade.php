@if ($doublons['visibles']->isNotEmpty() || $doublons['masques'] > 0)
    <div class="bp-alert bp-alert-warning" role="status">
        <p><strong>Une fiche semble déjà exister pour ce contact.</strong> Vous pouvez continuer, mais vérifiez qu'il ne s'agit pas d'un doublon.</p>
        @foreach ($doublons['visibles'] as $d)
            <p><a href="{{ route($zone.'.victimes.show', $d->ulid) }}" target="_blank" rel="noopener">Ouvrir la fiche {{ $d->code }}</a></p>
        @endforeach
        @if ($doublons['masques'] > 0)
            <p>Une autre fiche existe hors de votre périmètre : contactez un administrateur pour la rapprocher.</p>
        @endif
    </div>
@endif
