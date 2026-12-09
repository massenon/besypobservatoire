<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Services\Notifications\PreferencesNotifications;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

/** Un pair a déclaré un cas (administrateurs). Numéro de cas seulement, dans l'application ; aucun e-mail en temps réel (résumé quotidien). */
final class CasDeclare extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(private readonly string $ulid, private readonly string $numero)
    {
        $this->afterCommit();
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return app(PreferencesNotifications::class)->canaux($notifiable, 'cas.declare');
    }

    /** @return array<string, string> */
    public function toDatabase(object $notifiable): array
    {
        return ['code' => 'cas.declare', 'titre' => 'Nouveau cas déclaré ('.$this->numero.')', 'url' => route('admin.cas.show', $this->ulid, false)];
    }
}
