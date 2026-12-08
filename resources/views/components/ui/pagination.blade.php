@props(['pager'])
@if ($pager->hasPages())
    <nav class="pager" aria-label="Pagination">
        <button type="button" class="bp-btn bp-btn-secondary bp-btn-sm" wire:click="previousPage" @disabled($pager->onFirstPage())>Précédent</button>
        <span>Page {{ $pager->currentPage() }} sur {{ $pager->lastPage() }} ({{ $pager->total() }} résultats)</span>
        <button type="button" class="bp-btn bp-btn-secondary bp-btn-sm" wire:click="nextPage" @disabled(! $pager->hasMorePages())>Suivant</button>
    </nav>
@endif
