<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\User;
use App\Services\Notifications\PreferencesNotifications;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

/** Un cas passe à un statut final ou est rouvert par quelqu'un d'autre que le destinataire. Numéro et statut seulement, dans l'application. */
final class CasTermine extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(private readonly string $ulid, private readonly string $numero, private readonly string $statutLibelle, private readonly bool $reouvert)
    {
        $this->afterCommit();
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return app(PreferencesNotifications::class)->canaux($notifiable, 'cas.clos');
    }

    /** @return array<string, string> */
    public function toDatabase(object $notifiable): array
    {
        $zone = $notifiable instanceof User && $notifiable->estAdmin() ? 'admin' : 'pair';

        return [
            'code' => 'cas.clos',
            'titre' => $this->reouvert ? 'Le cas '.$this->numero.' a été rouvert' : 'Le cas '.$this->numero.' est passé au statut « '.$this->statutLibelle.' »',
            'url' => route($zone.'.cas.show', $this->ulid, false),
        ];
    }
}
