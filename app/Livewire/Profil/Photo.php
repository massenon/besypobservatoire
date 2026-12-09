<?php

declare(strict_types=1);

namespace App\Livewire\Profil;

use App\Actions\Pairs\GererPhotoProfil;
use App\Domain\Exceptions\FichierRefuse;
use Illuminate\Contracts\View\View;
use Illuminate\Http\UploadedFile;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/** Photo de profil privée de l'utilisateur connecté (EX-PAI-05). Aucun identifiant exposé : l'utilisateur ne peut agir que sur lui-même. */
class Photo extends Component
{
    use WithFileUploads;

    public ?TemporaryUploadedFile $photo = null;

    public function enregistrer(GererPhotoProfil $action): void
    {
        $utilisateur = auth()->user();
        abort_if($utilisateur === null, 401);
        $this->validate(['photo' => ['required', 'file', 'max:5120']], ['photo.required' => 'Choisissez une image.', 'photo.max' => 'Cette image dépasse 5 Mo.'], ['photo' => 'photo']);
        try {
            $action->remplacer($utilisateur, $this->photo instanceof UploadedFile ? $this->photo : throw FichierRefuse::illisible());
        } catch (FichierRefuse $e) {
            $this->addError('photo', $e->getMessage());

            return;
        }
        $this->reset('photo');
        $this->dispatch('toast', type: 'success', message: 'Photo de profil enregistrée.');
    }

    /** @param array<string, mixed> $valeurs */
    public function retirer(array $valeurs = []): void
    {
        $utilisateur = auth()->user();
        abort_if($utilisateur === null, 401);
        app(GererPhotoProfil::class)->retirer($utilisateur);
        $this->dispatch('toast', type: 'success', message: 'Photo de profil retirée.');
    }

    public function render(): View
    {
        return view('livewire.profil.photo', ['actuelle' => auth()->user()?->photoProfil()->first()]);
    }
}
