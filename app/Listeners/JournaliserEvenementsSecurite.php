<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Models\User;
use App\Services\Journal\Journal;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Auth\Events\PasswordResetLinkSent;
use Illuminate\Events\Dispatcher;
use Laravel\Fortify\Events\RecoveryCodesGenerated;
use Laravel\Fortify\Events\TwoFactorAuthenticationConfirmed;
use Laravel\Fortify\Events\TwoFactorAuthenticationDisabled;
use Laravel\Fortify\Events\TwoFactorAuthenticationEnabled;
use Laravel\Fortify\Events\TwoFactorAuthenticationFailed;
use Laravel\Fortify\Events\ValidTwoFactorAuthenticationCodeProvided;

/** Journal de sécurité (SECURITE_LOGIN §7) : aucun secret, aucune donnée de victime. */
final class JournaliserEvenementsSecurite
{
    /** @return array<string, mixed> */
    public function subscribe(Dispatcher $events): array
    {
        return [
            Login::class => 'connexion',
            Logout::class => 'deconnexion',
            Lockout::class => 'limitation',
            PasswordResetLinkSent::class => 'lienEnvoye',
            TwoFactorAuthenticationEnabled::class => fn ($e) => $this->acteur('2fa.activation_demandee', $e->user),
            TwoFactorAuthenticationConfirmed::class => fn ($e) => $this->acteur('2fa.activee', $e->user),
            TwoFactorAuthenticationDisabled::class => fn ($e) => $this->acteur('2fa.desactivee', $e->user),
            TwoFactorAuthenticationFailed::class => fn ($e) => $this->acteur('2fa.echec', $e->user),
            ValidTwoFactorAuthenticationCodeProvided::class => fn ($e) => $this->acteur('2fa.code_valide', $e->user),
            RecoveryCodesGenerated::class => fn ($e) => $this->acteur('2fa.codes_secours_regeneres', $e->user),
        ];
    }

    public function connexion(Login $event): void
    {
        // Nouvelle session logique : les compteurs de la politique repartent de zéro.
        session()->forget(['verrouille', 'activite_a', 'debut_a']);
        if ($event->user instanceof User) {
            $event->user->forceFill(['last_seen_at' => now()])->saveQuietly();
        }
    }

    public function deconnexion(Logout $event): void
    {
        if ($event->user instanceof User) {
            Journal::securite('logout', $event->user);
        }
    }

    public function limitation(Lockout $event): void
    {
        Journal::securite('login.limite_atteinte', null, ['email_hash' => Journal::empreinteEmail((string) $event->request->input('email'))]);
    }

    public function lienEnvoye(PasswordResetLinkSent $event): void
    {
        Journal::securite('mot_de_passe.lien_envoye', $event->user instanceof User ? $event->user : null);
    }

    private function acteur(string $evenement, mixed $user): void
    {
        Journal::securite($evenement, $user instanceof User ? $user : null);
    }
}
