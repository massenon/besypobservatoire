<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\User;
use App\Services\Notifications\PreferencesNotifications;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Alerte aux administrateurs : un cas ou un suivi a été enregistré sans consentement actif (D-46). Numéro de cas seulement : aucune identité. */
final class CasSansConsentement extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(private readonly string $ulid, private readonly string $numero, private readonly bool $suivi) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return app(PreferencesNotifications::class)->canaux($notifiable, 'cas.sans_consentement');
    }

    /** @return array<string, string> */
    public function toDatabase(object $notifiable): array
    {
        return ['code' => 'cas.sans_consentement', 'titre' => 'Enregistrement sans consentement actif ('.$this->numero.')', 'url' => route('admin.cas.show', $this->ulid, false)];
    }

    public function toMail(User $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Enregistrement sans consentement actif')
            ->greeting('Bonjour '.$notifiable->prenom.',')
            ->line(($this->suivi ? 'Un suivi a été ajouté à un cas' : 'Un cas a été déclaré').' sans consentement actif, avec une justification.')
            ->line('Examinez le motif dans la fiche du cas.')
            ->action('Ouvrir l\'application', route('admin.cas.show', $this->ulid));
    }
}
