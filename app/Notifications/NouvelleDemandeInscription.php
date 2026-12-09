<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\User;
use App\Services\Notifications\PreferencesNotifications;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Aux administrateurs : une inscription (e-mail vérifié) attend une décision. Aucune donnée personnelle dans le message. */
final class NouvelleDemandeInscription extends Notification implements ShouldQueue
{
    use Queueable;

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return app(PreferencesNotifications::class)->canaux($notifiable, 'compte.inscription');
    }

    /** @return array<string, string> */
    public function toDatabase(object $notifiable): array
    {
        return [
            'code' => 'compte.inscription',
            'titre' => 'Une inscription attend votre approbation',
            'url' => route('admin.demandes.index', [], false),
        ];
    }

    public function toMail(User $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Une inscription attend votre approbation')
            ->greeting('Bonjour '.$notifiable->prenom.',')
            ->line('Un pair éducateur a confirmé son adresse e-mail : sa demande attend votre décision.')
            ->action('Voir les demandes', route('admin.demandes.index'))
            ->line('Aucun accès n\'est accordé tant que la demande n\'est pas approuvée.');
    }
}
