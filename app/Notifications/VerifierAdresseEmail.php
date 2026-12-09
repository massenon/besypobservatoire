<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\URL;

/** Lien signé de vérification de l'adresse e-mail (60 min). Le lien fonctionne sans être connecté : le compte n'est pas encore approuvé. */
final class VerifierAdresseEmail extends Notification implements ShouldQueue
{
    use Queueable;

    public static function lien(User $user): string
    {
        return URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes(self::dureeMinutes()),
            ['ulid' => $user->ulid, 'hash' => sha1($user->email)],
        );
    }

    public static function dureeMinutes(): int
    {
        return 60;
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Confirmez votre adresse e-mail')
            ->greeting('Bonjour '.$notifiable->prenom.',')
            ->line('Vous avez demandé à rejoindre BESYPO Observatoire comme pair éducateur.')
            ->line('Confirmez votre adresse e-mail pour que votre demande soit transmise à un administrateur.')
            ->action('Confirmer mon adresse e-mail', self::lien($notifiable))
            ->line('Ce lien est valable '.self::dureeMinutes().' minutes.')
            ->line("Si vous n'êtes pas à l'origine de cette demande, ignorez ce message : aucun accès ne sera accordé.");
    }
}
