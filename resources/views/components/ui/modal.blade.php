@props(['id', 'titre', 'decrit' => null])
{{-- Fenêtre modale native <dialog> : focus piégé, Échap, arrière-plan inerte ; le focus revient au déclencheur à la fermeture. --}}
<dialog class="bp-dialog" id="{{ $id }}" wire:ignore.self x-data="modaleDialog" x-on:close="fermer"
        aria-labelledby="{{ $id }}-titre" @if ($decrit) aria-describedby="{{ $id }}-desc" @endif>
    <div class="bp-dialog-body">
        <h2 id="{{ $id }}-titre" class="mb-2">{{ $titre }}</h2>
        @if ($decrit) <p id="{{ $id }}-desc" class="mb-4">{{ $decrit }}</p> @endif
        {{ $slot }}
    </div>
</dialog>
