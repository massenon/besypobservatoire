@props(['colonne', 'libelle', 'tri', 'sens'])
<th scope="col" aria-sort="{{ $tri === $colonne ? ($sens === 'asc' ? 'ascending' : 'descending') : 'none' }}" {{ $attributes }}>
    <button type="button" class="th-sort" wire:click="trier('{{ $colonne }}')">{{ $libelle }}
        <span aria-hidden="true">{{ $tri === $colonne ? ($sens === 'asc' ? '▲' : '▼') : '↕' }}</span>
        <span class="sr-only">, trier</span>
    </button>
</th>
