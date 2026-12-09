<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\User;
use App\Services\Notifications\PreferencesNotifications;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

final class InscriptionApprouvee extends Notification implements ShouldQueue
{
    use Queueable;

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return app(PreferencesNotifications::class)->canaux($notifiable, 'compte.approuve');
    }

    /** @return array<string, string> */
    public function toDatabase(object $notifiable): array
    {
        return ['code' => 'compte.approuve', 'titre' => 'Votre compte est actif', 'url' => route('tableau-de-bord', [], false)];
    }

    public function toMail(User $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Votre compte est actif')
            ->greeting('Bonjour '.$notifiable->prenom.',')
            ->line('Un administrateur a approuvé votre inscription. Vous pouvez maintenant vous connecter.')
            ->action('Se connecter', route('login'))
            ->line('Nous vous recommandons d\'activer la double authentification dans « Sécurité du compte ».');
    }
}
