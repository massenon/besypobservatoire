<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\User;
use App\Services\Notifications\PreferencesNotifications;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Alerte aux administrateurs : un consentement a été retiré (traitement d'un droit). Aucune donnée d'identité ni de santé. */
final class ConsentementRetire extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(private readonly string $ulid) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return app(PreferencesNotifications::class)->canaux($notifiable, 'consentement.retire');
    }

    /** @return array<string, string> */
    public function toDatabase(object $notifiable): array
    {
        $route = $notifiable instanceof User && $notifiable->estAdmin() ? 'admin.victimes.show' : 'pair.victimes.show';

        return ['code' => 'consentement.retire', 'titre' => 'Un consentement a été retiré', 'url' => route($route, $this->ulid, false)];
    }

    public function toMail(User $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Un consentement a été retiré')
            ->greeting('Bonjour '.$notifiable->prenom.',')
            ->line('Le consentement d\'une personne accompagnée a été retiré.')
            ->line('Examinez la suite à donner dans l\'application (droit d\'effacement ou de limitation).')
            ->action('Ouvrir l\'application', route('admin.victimes.show', $this->ulid));
    }
}
