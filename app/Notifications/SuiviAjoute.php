<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Services\Notifications\PreferencesNotifications;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

/** Un administrateur a ajouté un suivi à un cas dont le destinataire est responsable. Numéro de cas seulement. */
final class SuiviAjoute extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(private readonly string $ulid, private readonly string $numero)
    {
        $this->afterCommit();
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return app(PreferencesNotifications::class)->canaux($notifiable, 'suivi.ajoute');
    }

    /** @return array<string, string> */
    public function toDatabase(object $notifiable): array
    {
        return ['code' => 'suivi.ajoute', 'titre' => 'Nouveau suivi sur le cas '.$this->numero, 'url' => route('pair.cas.show', ['cas' => $this->ulid, 'onglet' => 'suivi'], false)];
    }
}
