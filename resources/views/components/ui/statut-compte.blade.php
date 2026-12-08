@props(['statut'])
@php
    $icones = ['actif' => '●', 'en_attente' => '◐', 'suspendu' => '‖', 'archive' => '▢'];
@endphp
<span class="bp-badge bp-badge-compte-{{ $statut->value }}"><span aria-hidden="true">{{ $icones[$statut->value] ?? '' }}</span>{{ $statut->libelle() }}</span>
