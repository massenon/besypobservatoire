<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Envoyé quand une demande ne peut pas aboutir (adresse ou téléphone déjà utilisés). L'écran de l'inscription reste
 * identique dans tous les cas : seul le titulaire de l'adresse apprend la raison, par e-mail (pas d'énumération).
 */
final class InscriptionNonAboutie extends Notification implements ShouldQueue
{
    use Queueable;

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Votre demande d\'inscription n\'a pas pu aboutir')
            ->greeting('Bonjour,')
            ->line('Une demande d\'inscription à BESYPO Observatoire a été faite avec cette adresse e-mail, mais elle n\'a pas pu aboutir : un compte ou une demande existe déjà avec ces informations.')
            ->line('Si vous avez déjà un compte, connectez-vous ou utilisez « Mot de passe oublié ». Si votre demande est en attente, un administrateur la traitera prochainement.')
            ->action('Se connecter', route('login'))
            ->line("Si vous n'êtes pas à l'origine de cette demande, ignorez ce message : votre compte n'est pas affecté.");
    }
}
