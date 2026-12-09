<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Invitation à activer son compte (lien à usage unique, 72 h). Le jeton n'est jamais stocké en clair. */
final class InvitationPair extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(private readonly string $jeton, private readonly int $heures = 72) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Votre invitation à BESYPO Observatoire')
            ->greeting('Bonjour '.$notifiable->prenom.',')
            ->line('BESYP vous invite à rejoindre l\'Observatoire comme pair éducateur.')
            ->line('Choisissez votre mot de passe et acceptez la charte de confidentialité pour activer votre compte.')
            ->action('Activer mon compte', route('invitation.afficher', ['jeton' => $this->jeton]))
            ->line('Ce lien est valable '.$this->heures.' heures et ne peut servir qu\'une fois.')
            ->line('Si vous n\'attendiez pas cette invitation, ignorez ce message : rien ne sera activé.');
    }
}
