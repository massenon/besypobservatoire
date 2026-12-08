<?php

declare(strict_types=1);

namespace App\Livewire\Auth;

use App\Actions\Pairs\AccepterInvitation;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * SCR-AUT-07 : première connexion d'un pair invité par un administrateur. Mot de passe puis engagement de confidentialité ;
 * le compte devient actif. Lien à usage unique (72 h), message identique pour tout lien invalide.
 * La double authentification (obligatoire selon le réglage) est proposée à la première connexion.
 */
#[Layout('layouts.auth', ['title' => 'Activer mon compte', 'width' => '560'])]
#[Title('Activer mon compte')]
class Invitation extends Component
{
    #[Locked]
    public string $jeton = '';

    #[Locked]
    public bool $valide = false;

    #[Locked]
    public string $prenom = '';

    public string $motDePasse = '';

    public string $motDePasseConfirmation = '';

    public bool $accepteConfidentialite = false;

    public bool $accepteUsageDonnees = false;

    public bool $accepteConditions = false;

    public function mount(string $jeton): void
    {
        $this->jeton = $jeton;
        $invitation = strlen($jeton) === 48 ? AccepterInvitation::trouver($jeton) : null;
        $this->valide = $invitation !== null;
        $this->prenom = $invitation?->user->prenom ?? '';
    }

    public function activer(AccepterInvitation $accepter): void
    {
        $cle = 'invitation:'.request()->ip();
        if (RateLimiter::tooManyAttempts($cle, 10)) {
            $this->addError('general', 'Trop de tentatives. Réessayez dans un moment.');

            return;
        }
        RateLimiter::hit($cle, 900);

        $invitation = strlen($this->jeton) === 48 ? AccepterInvitation::trouver($this->jeton) : null;
        if ($invitation === null) {
            $this->valide = false;

            return;
        }
        $user = $invitation->user;

        $this->validate([
            'motDePasse' => ['required', 'string', Password::default(), $this->distinctDesIdentifiants($user)],
            'motDePasseConfirmation' => ['required', 'string', 'same:motDePasse'],
            'accepteConfidentialite' => ['accepted'],
            'accepteUsageDonnees' => ['accepted'],
            'accepteConditions' => ['accepted'],
        ], [], [
            'motDePasse' => 'mot de passe',
            'motDePasseConfirmation' => 'confirmation du mot de passe',
            'accepteConfidentialite' => 'engagement de confidentialité',
            'accepteUsageDonnees' => 'engagement sur l\'usage des données',
            'accepteConditions' => 'conditions d\'utilisation',
        ]);

        if (! $accepter->handle($this->jeton, $this->motDePasse)) {
            $this->valide = false;
            $this->reset('motDePasse', 'motDePasseConfirmation');

            return;
        }

        $this->reset('motDePasse', 'motDePasseConfirmation');
        session()->flash('toast', ['type' => 'success', 'message' => 'Votre compte est actif. Connectez-vous pour commencer.']);
        $this->redirectRoute('login');
    }

    public function render(): View
    {
        return view('livewire.auth.invitation');
    }

    private function distinctDesIdentifiants(User $user): \Closure
    {
        return function (string $attribut, mixed $valeur, \Closure $echec) use ($user): void {
            $mdp = Str::lower((string) $valeur);
            foreach ([Str::before(Str::lower($user->email), '@'), Str::lower($user->prenom), Str::lower($user->nom)] as $morceau) {
                if (mb_strlen($morceau) >= 4 && str_contains($mdp, $morceau)) {
                    $echec('Le mot de passe ne doit pas contenir votre adresse e-mail, votre prénom ou votre nom.');

                    return;
                }
            }
        };
    }
}
