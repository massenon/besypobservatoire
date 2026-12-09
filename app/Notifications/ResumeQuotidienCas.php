<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\User;
use App\Services\Notifications\PreferencesNotifications;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Résumé du matin pour les administrateurs : un NOMBRE de cas déclarés, rien d'autre (aucun numéro, aucun nom). E-mail seulement. */
final class ResumeQuotidienCas extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(private readonly int $nombre)
    {
        $this->afterCommit();
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return app(PreferencesNotifications::class)->canaux($notifiable, 'cas.resume_quotidien');
    }

    public function toMail(User $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Résumé du jour : '.($this->nombre === 1 ? '1 nouveau cas' : $this->nombre.' nouveaux cas'))
            ->greeting('Bonjour '.$notifiable->prenom.',')
            ->line($this->nombre === 1 ? '1 cas a été déclaré ces dernières 24 heures.' : $this->nombre.' cas ont été déclarés ces dernières 24 heures.')
            ->line('Aucune information sur les cas n\'est donnée dans ce message : connectez-vous pour les consulter.')
            ->action('Ouvrir l\'application', route('admin.cas.index'));
    }
}
