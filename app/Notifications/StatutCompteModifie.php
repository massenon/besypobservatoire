<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Domain\Enums\StatutUtilisateur;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Prévient un pair que son compte est suspendu, réactivé ou archivé. Volontairement sobre : jamais de motif (il reste au journal),
 * jamais de nom d'administrateur, de victime ni de dossier.
 */
final class StatutCompteModifie extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(private readonly StatutUtilisateur $vers, private readonly bool $restauration = false) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        $mail = (new MailMessage)->greeting('Bonjour '.$notifiable->prenom.',');

        return match (true) {
            $this->vers === StatutUtilisateur::Suspendu => $mail->subject('Votre compte est suspendu')
                ->line('Votre compte BESYPO Observatoire a été suspendu par un administrateur. Vous ne pouvez plus vous connecter pour le moment.')
                ->line('Pour en savoir plus ou demander sa réactivation, répondez à votre contact habituel chez BESYP.'),
            $this->vers === StatutUtilisateur::Archive => $mail->subject('Votre compte est archivé')
                ->line('Votre compte BESYPO Observatoire a été archivé. Il est conservé mais vous ne pouvez plus vous connecter.')
                ->line('Si vous pensez que c\'est une erreur, contactez BESYP.'),
            default => $mail->subject($this->restauration ? 'Votre compte est de nouveau actif' : 'Votre compte est réactivé')
                ->line('Votre compte BESYPO Observatoire est de nouveau actif : vous pouvez vous connecter.')
                ->action('Se connecter', route('login'))
                ->line('Si vous n\'étiez pas au courant de cette décision, contactez BESYP.'),
        };
    }
}
