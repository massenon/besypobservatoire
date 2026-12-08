<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Auth\VerifierEmailInscription;
use App\Domain\Enums\StatutUtilisateur;
use App\Models\User;
use App\Notifications\VerifierAdresseEmail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\View\View;

/**
 * Vérification de l'adresse e-mail d'une demande d'inscription. Accessible sans connexion (le compte n'est pas encore
 * approuvé) : le lien signé (60 min) suffit, et il ne donne aucun accès, seulement la transmission de la demande aux admins.
 */
final class VerificationEmailController extends Controller
{
    public function avis(): View
    {
        return view('auth.verification-email');
    }

    public function verifier(Request $request, string $ulid, string $hash, VerifierEmailInscription $action): RedirectResponse
    {
        $user = User::query()->where('ulid', $ulid)->first();

        // Lien signé valide mais compte absent, ou adresse modifiée depuis l'envoi : réponse neutre.
        if ($user === null || ! hash_equals(sha1($user->email), $hash)) {
            return redirect()->route('login')->with('toast', ['type' => 'error', 'message' => 'Ce lien n\'est plus valable.']);
        }

        if ($user->statut === StatutUtilisateur::Actif) {
            return redirect()->route('login')->with('toast', ['type' => 'info', 'message' => 'Votre adresse est déjà confirmée. Connectez-vous.']);
        }

        if ($user->statut !== StatutUtilisateur::EnAttente) {
            return redirect()->route('login')->with('toast', ['type' => 'error', 'message' => 'Ce lien n\'est plus valable.']);
        }

        $action->handle($user);

        return redirect()->route('attente-approbation')->with('toast', ['type' => 'success', 'message' => 'Adresse e-mail confirmée.']);
    }

    /** Renvoi du lien : même réponse que l'adresse existe ou non ; 6 envois par heure et par couple IP + adresse. */
    public function renvoyer(Request $request): RedirectResponse
    {
        $donnees = $request->validate(['email' => ['required', 'string', 'email:rfc', 'max:190']]);
        $email = mb_strtolower(trim($donnees['email']));

        $cle = 'verification:'.$request->ip().'|'.hash('sha256', $email);
        if (RateLimiter::tooManyAttempts($cle, 6)) {
            abort(429, 'Trop de demandes. Réessayez plus tard.');
        }
        RateLimiter::hit($cle, 3600);

        $user = User::query()
            ->where('email', $email)
            ->where('statut', StatutUtilisateur::EnAttente->value)
            ->whereNull('email_verified_at')
            ->first();
        $user?->notify(new VerifierAdresseEmail);

        return redirect()->route('verification.notice')
            ->with('status', 'verification-link-sent')
            ->with('inscription_email', $email);
    }
}
