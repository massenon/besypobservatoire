<?php

declare(strict_types=1);

namespace App\Providers;

use App\Actions\Fortify\ResetUserPassword;
use App\Actions\Fortify\UpdateUserPassword;
use App\Domain\Enums\StatutUtilisateur;
use App\Http\Responses\ReponseDeconnexion;
use App\Http\Responses\ReponseLienReinitialisationNeutre;
use App\Models\User;
use App\Services\Journal\Journal;
use App\Services\Parametres\Parametres;
use App\Services\Securite\PolitiqueSession;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Laravel\Fortify\Contracts\FailedPasswordResetLinkRequestResponse;
use Laravel\Fortify\Contracts\LogoutResponse;
use Laravel\Fortify\Contracts\SuccessfulPasswordResetLinkRequestResponse;
use Laravel\Fortify\Fortify;

/** Configuration de Fortify : vues, authentification maison (verrouillage, neutralité), limiteurs. */
class FortifyServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(LogoutResponse::class, ReponseDeconnexion::class);
        $this->app->singleton(FailedPasswordResetLinkRequestResponse::class, ReponseLienReinitialisationNeutre::class);
        $this->app->singleton(SuccessfulPasswordResetLinkRequestResponse::class, ReponseLienReinitialisationNeutre::class);
    }

    public function boot(): void
    {
        Fortify::resetUserPasswordsUsing(ResetUserPassword::class);
        Fortify::updateUserPasswordsUsing(UpdateUserPassword::class);

        Fortify::loginView(fn () => view('auth.login'));
        Fortify::requestPasswordResetLinkView(fn () => view('auth.mot-de-passe-oublie'));
        Fortify::resetPasswordView(fn (Request $request) => view('auth.reinitialiser', ['request' => $request]));
        Fortify::verifyEmailView(fn () => view('auth.verification-email'));
        Fortify::twoFactorChallengeView(fn () => view('auth.double-facteur'));
        Fortify::confirmPasswordView(fn () => view('auth.confirmer-mot-de-passe'));

        Fortify::authenticateUsing(fn (Request $request) => $this->authentifier($request));

        RateLimiter::for('login', function (Request $request) {
            $cle = Str::transliterate(Str::lower((string) $request->input(Fortify::username())).'|'.$request->ip());

            return [
                Limit::perMinute(5)->by($cle),   // R-RATE-1
                Limit::perMinute(30)->by($request->ip()), // R-RATE-2
            ];
        });

        RateLimiter::for('two-factor', fn (Request $request) => Limit::perMinute(5)->by((string) $request->session()->get('login.id')));
        RateLimiter::for('deverrouillage', fn (Request $request) => Limit::perMinutes(15, 5)->by((string) $request->user()?->id));
    }

    /**
     * Connexion : réponse identique pour compte inconnu, mauvais mot de passe, compte verrouillé ou indisponible.
     * Une vérification de hachage est toujours faite (hash factice) pour égaliser le temps de réponse.
     */
    private function authentifier(Request $request): ?User
    {
        $email = Str::lower(trim((string) $request->input(Fortify::username())));
        $saisi = (string) $request->input('password');

        /** @var User|null $user */
        $user = User::query()->where('email', $email)->first();

        static $factice = null;
        $factice ??= Hash::make(Str::random(40));
        $valide = Hash::check($saisi, $user instanceof User ? ($user->password ?? $factice) : $factice);

        if ($user === null) {
            Journal::securite('login.echec', null, ['email_hash' => Journal::empreinteEmail($email)]);

            return null;
        }

        if ($user->verrouille_jusqua?->isFuture()) {
            Journal::securite('login.refuse_verrouille', $user);

            return null;
        }

        if (! $valide || $user->password === null) {
            $this->enregistrerEchec($user);

            return null;
        }

        if ($user->statut !== StatutUtilisateur::Actif) {
            Journal::securite('login.refuse_statut', $user, ['statut' => $user->statut->value]);

            return null;
        }

        $user->forceFill(['connexions_echouees' => 0, 'verrouille_jusqua' => null])->save();

        // Durée du cookie « se souvenir de moi » selon le rôle (courte pour les admins).
        Auth::guard('web')->setRememberDuration(app(PolitiqueSession::class)->dureeRememberMinutes($user));

        Journal::securite('login.succes', $user);

        return $user;
    }

    /** Verrouillage progressif : 5 échecs puis 15 min, 10 échecs puis 60 min (R-RATE-1). */
    private function enregistrerEchec(User $user): void
    {
        $echecs = $user->connexions_echouees + 1;
        $seuil = max(3, $this->app->make(Parametres::class)->entier('securite.tentatives_max', (int) config('besypo.login.echecs_avant_verrou')) ?? 5);
        $paliers = config('besypo.login.paliers_minutes');
        $verrou = null;

        if ($echecs >= $seuil) {
            $indice = min(intdiv($echecs, $seuil) - 1, count($paliers) - 1);
            $verrou = now()->addMinutes($paliers[$indice]);
        }

        $user->forceFill(['connexions_echouees' => $echecs, 'verrouille_jusqua' => $verrou])->save();

        Journal::securite($verrou ? 'login.verrouillage' : 'login.echec', $user, ['echecs' => $echecs]);
    }
}
