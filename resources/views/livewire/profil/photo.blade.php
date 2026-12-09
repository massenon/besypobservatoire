<section class="bp-card bp-card-app mt-6" aria-labelledby="titre-photo">
    <h2 id="titre-photo">Photo de profil</h2>
    <p class="bp-hint mb-4">Facultative. Visible de vous et des administrateurs seulement, jamais publique. JPEG, PNG ou WebP, 5 Mo au maximum.</p>
    @if ($actuelle)
        <figure class="mb-4"><img class="photo-victime" src="{{ route('pieces.telecharger', ['ulid' => $actuelle->ulid, 'apercu' => 1]) }}" alt="Votre photo de profil" width="160" height="160"></figure>
    @endif
    <form wire:submit="enregistrer" novalidate>
        <div class="bp-field">
            <label class="bp-label" for="f-photo-profil">{{ $actuelle ? 'Remplacer la photo' : 'Choisir une photo' }}</label>
            <input class="bp-input" id="f-photo-profil" type="file" accept="image/jpeg,image/png,image/webp" wire:model="photo" @error('photo') aria-invalid="true" aria-describedby="f-photo-profil-err" @enderror>
            @error('photo') <p class="bp-error" id="f-photo-profil-err">{{ $message }}</p> @enderror
        </div>
        <div class="row-actions">
            <button type="submit" class="bp-btn bp-btn-primary" wire:loading.attr="disabled" wire:target="enregistrer,photo">Enregistrer la photo</button>
            @if ($actuelle)
                <x-ui.confirm-btn class="bp-btn bp-btn-secondary" :config="\App\Support\Confirmation::fenetre('Retirer votre photo de profil ?', 'Le fichier sera supprimé du stockage.', 'Retirer', 'retirer', [], true)">Retirer la photo</x-ui.confirm-btn>
            @endif
        </div>
    </form>
</section>
