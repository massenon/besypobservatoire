<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\Cas;
use App\Models\User;
use App\Services\Notifications\PreferencesNotifications;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Rappel groupé : des cas non terminés n'ont reçu aucun suivi depuis N jours (EX-NTF-04). Un nombre et un lien vers la liste filtrée :
 * jamais de numéro de cas ni de nom, ni dans l'application ni dans l'e-mail.
 */
final class RappelCasSansSuivi extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(private readonly int $nombre, private readonly int $jours)
    {
        $this->afterCommit();
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return app(PreferencesNotifications::class)->canaux($notifiable, 'cas.rappel_sans_suivi');
    }

    /** @return array<string, string|int> */
    public function toDatabase(object $notifiable): array
    {
        return ['code' => 'cas.rappel_sans_suivi', 'titre' => $this->phrase(), 'nombre' => $this->nombre, 'url' => $this->url($notifiable, false)];
    }

    public function toMail(User $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Rappel : des cas attendent un suivi')
            ->greeting('Bonjour '.$notifiable->prenom.',')
            ->line($this->phrase().'.')
            ->line('Connectez-vous à l\'application pour les consulter.')
            ->action('Ouvrir l\'application', $this->url($notifiable));
    }

    private function phrase(): string
    {
        return $this->nombre === 1
            ? '1 cas n\'a reçu aucun suivi depuis plus de '.$this->jours.' jours'
            : $this->nombre.' cas n\'ont reçu aucun suivi depuis plus de '.$this->jours.' jours';
    }

    private function url(object $notifiable, bool $absolu = true): string
    {
        $zone = $notifiable instanceof User && $notifiable->estAdmin() ? 'admin' : 'pair';
        $seuil = in_array((string) $this->jours, ['7', '15', '30', '60'], true) ? (string) $this->jours : '30';

        return route($zone.'.cas.index', ['sans_suivi' => $seuil], $absolu);
    }
}
