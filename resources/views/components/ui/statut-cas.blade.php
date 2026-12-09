@props(['statut'])
<span class="bp-badge {{ $statut->classeBadge() }}"><span aria-hidden="true">{{ $statut->icone() }}</span>{{ $statut->libelle() }}</span>
