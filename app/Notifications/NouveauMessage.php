<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\User;
use App\Services\Notifications\PreferencesNotifications;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Nouveau message dans la messagerie interne. Ni auteur, ni texte, ni donnée de personne : un type, un lien (R-N2, RG-032). */
final class NouveauMessage extends Notification implements ShouldQueue
{
    use Queueable;

    /** @param ?array{ulid: string, numero: string} $cas cas lié (numéro seulement dans l'application, jamais dans l'e-mail) */
    public function __construct(private readonly string $conversationUlid, private readonly ?array $cas = null)
    {
        $this->afterCommit();
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return app(PreferencesNotifications::class)->canaux($notifiable, 'chat.message');
    }

    /** @return array<string, string> */
    public function toDatabase(object $notifiable): array
    {
        return [
            'code' => 'chat.message',
            'titre' => $this->cas === null ? 'Nouveau message' : 'Nouveau message sur le cas '.$this->cas['numero'],
            'conversation' => $this->conversationUlid,
            'url' => $this->url($notifiable, false),
        ];
    }

    public function toMail(User $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Nouveau message')
            ->greeting('Bonjour '.$notifiable->prenom.',')
            ->line('Vous avez un nouveau message dans la messagerie interne.')
            ->line('Connectez-vous à l\'application pour le lire.')
            ->action('Ouvrir l\'application', $this->url($notifiable));
    }

    private function url(object $notifiable, bool $absolu = true): string
    {
        if ($this->cas !== null) {
            $zone = $notifiable instanceof User && $notifiable->estAdmin() ? 'admin' : 'pair';

            return route($zone.'.cas.show', ['cas' => $this->cas['ulid'], 'onglet' => 'messages'], $absolu);
        }

        return route('messages.show', $this->conversationUlid, $absolu);
    }
}
