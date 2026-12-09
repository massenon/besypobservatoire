<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

final class InscriptionRefusee extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(private readonly string $motif) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject('Votre demande d\'inscription n\'a pas été retenue')
            ->greeting('Bonjour '.$notifiable->prenom.',')
            ->line('Après examen, votre demande d\'inscription à BESYPO Observatoire n\'a pas été retenue.')
            ->line('Motif communiqué par l\'administrateur : '.$this->motif);

        if (config('besypo.contact_email')) {
            $mail->line('Pour toute question, écrivez à '.config('besypo.contact_email').'.');
        }

        return $mail;
    }
}
