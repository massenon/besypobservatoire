<?php

declare(strict_types=1);

namespace App\Actions\Chat;

use App\Domain\Exceptions\ActionChatRefusee;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use App\Services\Journal\Journal;
use Illuminate\Support\Facades\Gate;

/**
 * Masquage d'un message par un administrateur (SCR-CHT-02), avec motif obligatoire (chiffré), réversible. Le contenu n'est jamais
 * détruit (RG-031) : les non-administrateurs voient « message masqué ». Le journal ne garde ni le texte ni le motif.
 */
final class MasquerMessage
{
    public function masquer(Conversation $conversation, Message $message, string $motif, User $acteur): void
    {
        $this->controler($conversation, $message, $acteur);
        $motif = mb_substr(trim($motif), 0, 255);
        if ($motif === '') {
            throw ActionChatRefusee::motifObligatoire();
        }
        $message->forceFill(['masque' => true, 'masque_par_id' => $acteur->id, 'masque_le' => now(), 'masque_motif' => $motif])->save();
        Journal::gestion('chat', 'message.masque', $acteur, $conversation, ['message' => $message->id]);
    }

    public function retablir(Conversation $conversation, Message $message, User $acteur): void
    {
        $this->controler($conversation, $message, $acteur);
        $message->forceFill(['masque' => false, 'masque_par_id' => null, 'masque_le' => null, 'masque_motif' => null])->save();
        Journal::gestion('chat', 'message.retabli', $acteur, $conversation, ['message' => $message->id]);
    }

    private function controler(Conversation $conversation, Message $message, User $acteur): void
    {
        if (! $acteur->estAdmin()) {
            throw ActionChatRefusee::masquageReserve();
        }
        abort_unless($message->conversation_id === $conversation->id, 404);
        abort_unless(Conversation::query()->lisiblesPar($acteur)->whereKey($conversation->getKey())->exists(), 404);
        Gate::forUser($acteur)->authorize('masquer', $conversation);
    }
}
