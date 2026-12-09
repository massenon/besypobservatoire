<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Models\User;
use App\Notifications\ConnexionNouvelAppareil;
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
use Spatie\Activitylog\Models\Activity;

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
            $this->alerterNouvelAppareil($event->user);
        }
    }

    /**
     * Alerte de sécurité (catalogue `securite.connexion`, non désactivable) : connexion depuis un navigateur/système ou un réseau
     * (/24) jamais vu dans le journal de ce compte. La toute première connexion n'alerte pas. Aucune IP dans le message.
     */
    private function alerterNouvelAppareil(User $user): void
    {
        $ip = Journal::ipTronquee(request()->ip());
        $agent = Journal::agentResume(request()->userAgent());
        $connexions = Activity::query()->where('log_name', 'securite')->where('event', 'login.succes')
            ->where('causer_type', $user->getMorphClass())->where('causer_id', $user->id);
        $fenetre = now()->subMinutes(2);
        // Seulement quand CETTE requête vient d'ouvrir une session par identifiants (pas une reconnexion par cookie « se souvenir de moi »).
        // Le contrôle d'identifiants peut écrire plusieurs lignes `login.succes` pour une connexion : on les écarte (fenêtre de 2 min).
        if (! (clone $connexions)->where('created_at', '>=', $fenetre)->exists()) {
            return;
        }
        $anterieures = (clone $connexions)->where('created_at', '<', $fenetre);
        if (! (clone $anterieures)->exists()) {
            return;
        }
        $connu = (clone $anterieures)->where('ip', $ip)->where('properties->agent', $agent)->exists();
        if (! $connu) {
            $user->notify(new ConnexionNouvelAppareil($agent, now()->translatedFormat('j F Y à H\hi')));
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
