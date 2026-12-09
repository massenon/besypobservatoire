<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\User;
use App\Services\Notifications\PreferencesNotifications;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Un administrateur vous a attribué un ou plusieurs cas (D-45). Numéros de cas seulement : aucune identité, aucun motif. */
final class CasAttribue extends Notification implements ShouldQueue
{
    use Queueable;

    /** @param list<string> $numeros */
    public function __construct(private readonly string $ulidUnique, private readonly array $numeros) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return app(PreferencesNotifications::class)->canaux($notifiable, 'cas.attribue');
    }

    /** @return array<string, string> */
    public function toDatabase(object $notifiable): array
    {
        $n = count($this->numeros);

        return ['code' => 'cas.attribue', 'titre' => $n === 1 ? 'Un cas vous a été attribué ('.$this->numeros[0].')' : $n.' cas vous ont été attribués', 'url' => $n === 1 ? route('pair.cas.show', $this->ulidUnique, false) : route('pair.cas.index', [], false)];
    }

    public function toMail(User $notifiable): MailMessage
    {
        $n = count($this->numeros);

        return (new MailMessage)
            ->subject($n === 1 ? 'Un cas vous a été attribué' : 'Des cas vous ont été attribués')
            ->greeting('Bonjour '.$notifiable->prenom.',')
            ->line($n === 1 ? 'Un cas vous a été attribué.' : $n.' cas vous ont été attribués.')
            ->line('Aucune information sur le cas n\'est donnée dans ce message : connectez-vous pour le consulter.')
            ->action('Ouvrir l\'application', $n === 1 ? route('pair.cas.show', $this->ulidUnique) : route('pair.cas.index'));
    }
}
