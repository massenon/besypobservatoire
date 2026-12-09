<?php

declare(strict_types=1);

namespace App\Livewire\Admin\Parametres;

use App\Domain\Enums\TypeParametre;
use App\Models\Parametre;
use App\Services\Journal\Journal;
use App\Services\Parametres\Parametres;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Component;
use Throwable;

/**
 * Onglet « E-mail » : expéditeur, nom d'affichage et test d'envoi. Les identifiants SMTP vivent dans .env et ne sont JAMAIS affichés
 * (seul le nom du transport l'est). Le test écrit à l'adresse de l'administrateur connecté, 3 fois par 15 minutes.
 */
class Courriel extends Component
{
    use AuthorizesRequests;

    public string $expediteur = '';

    public string $nomAffichage = '';

    public function mount(Parametres $p): void
    {
        $this->authorize('viewAny', Parametre::class);
        $this->expediteur = (string) $p->texte('email.expediteur', '');
        $this->nomAffichage = (string) $p->texte('email.nom', '');
    }

    public function enregistrer(Parametres $p): void
    {
        $this->authorize('update', Parametre::class);
        $this->validate([
            'expediteur' => ['nullable', 'email:rfc', 'max:190'],
            'nomAffichage' => ['nullable', 'string', 'max:100', 'regex:/^[^\r\n<>]*$/u'],
        ], ['nomAffichage.regex' => 'Le nom ne peut pas contenir de retour à la ligne ni de < >.'], ['expediteur' => 'adresse de l\'expéditeur', 'nomAffichage' => 'nom d\'affichage']);
        $acteur = auth()->user();
        $p->definir('email.expediteur', 'email', trim($this->expediteur) ?: null, TypeParametre::Texte, $acteur?->id);
        $p->definir('email.nom', 'email', trim($this->nomAffichage) ?: null, TypeParametre::Texte, $acteur?->id);
        Journal::gestion('parametres', 'parametres.email_modifies', $acteur, null, ['cles' => ['email.expediteur', 'email.nom']]);
        $this->dispatch('toast', type: 'success', message: 'Les modifications ont été enregistrées.');
    }

    public function tester(): void
    {
        $this->authorize('update', Parametre::class);
        $acteur = auth()->user();
        abort_if($acteur === null, 401);
        $cle = 'test-email:'.$acteur->id;
        if (RateLimiter::tooManyAttempts($cle, 3)) {
            $this->dispatch('toast', type: 'warning', message: 'Trop d\'essais : réessayez dans quelques minutes.');

            return;
        }
        RateLimiter::hit($cle, 900);
        try {
            Mail::raw('Ceci est un message de test de BESYPO Observatoire. Si vous le recevez, l\'envoi d\'e-mails fonctionne.', function ($m) use ($acteur): void {
                $m->to($acteur->email)->subject('Test d\'envoi BESYPO Observatoire');
            });
            Journal::gestion('parametres', 'parametres.email_test', $acteur, null, ['transport' => (string) config('mail.default'), 'resultat' => 'ok']);
            $this->dispatch('toast', type: 'success', message: 'Message de test envoyé à votre adresse.');
        } catch (Throwable) {
            Journal::gestion('parametres', 'parametres.email_test', $acteur, null, ['transport' => (string) config('mail.default'), 'resultat' => 'echec']);
            $this->dispatch('toast', type: 'error', message: 'L\'envoi a échoué. Vérifiez la configuration du serveur de messagerie.');
        }
    }

    public function render(): View
    {
        return view('livewire.admin.parametres.courriel', [
            'peutModifier' => (bool) auth()->user()?->can('update', Parametre::class),
            'transport' => (string) config('mail.default'),
            'defaut' => (string) config('mail.from.address'),
        ]);
    }
}
