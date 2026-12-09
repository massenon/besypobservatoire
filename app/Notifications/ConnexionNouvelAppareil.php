<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\User;
use App\Services\Notifications\PreferencesNotifications;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Alerte de sécurité : connexion depuis un appareil ou un réseau jamais vu. Non désactivable. Navigateur et système seulement (pas d'IP). */
final class ConnexionNouvelAppareil extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(private readonly string $appareil, private readonly string $quand)
    {
        $this->afterCommit();
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return app(PreferencesNotifications::class)->canaux($notifiable, 'securite.connexion');
    }

    /** @return array<string, string> */
    public function toDatabase(object $notifiable): array
    {
        return ['code' => 'securite.connexion', 'titre' => 'Nouvelle connexion à votre compte ('.$this->appareil.')', 'url' => route('profil.securite', [], false)];
    }

    public function toMail(User $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Nouvelle connexion à votre compte')
            ->greeting('Bonjour '.$notifiable->prenom.',')
            ->line('Une connexion à votre compte a eu lieu le '.$this->quand.' depuis un appareil ou un réseau que nous ne connaissions pas ('.$this->appareil.').')
            ->line('Si c\'était vous, ignorez ce message. Sinon, changez immédiatement votre mot de passe et déconnectez les autres appareils.')
            ->action('Sécurité du compte', route('profil.securite'));
    }
}
