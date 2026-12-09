@props(['statut'])
@php
    $icones = ['ouvert' => '○', 'en_cours' => '◐', 'transmis' => '➜', 'clos' => '✓'];
@endphp
<span class="bp-badge bp-badge-{{ $statut->value }}"><span aria-hidden="true">{{ $icones[$statut->value] ?? '' }}</span>{{ $statut->libelle() }}</span>
