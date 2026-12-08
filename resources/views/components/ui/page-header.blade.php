@props(['titre', 'sousTitre' => null])
<div class="page-header page-header-row">
    <div>
        <h1>{{ $titre }}</h1>
        @if ($sousTitre) <p class="bp-hint">{{ $sousTitre }}</p> @endif
    </div>
    @isset($actions)
        <div class="row-actions">{{ $actions }}</div>
    @endisset
</div>
