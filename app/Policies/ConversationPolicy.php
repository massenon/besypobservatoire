<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Conversation;
use App\Models\User;

/**
 * Chat INTERNE au personnel (D-06). Une conversation active n'est lisible que de ses participants ;
 * l'archive importée n'est lisible que des admins habilités, en lecture seule, et n'accepte jamais de message.
 */
final class ConversationPolicy
{
    public function view(User $user, Conversation $conversation): bool
    {
        if ($conversation->estArchive()) {
            return $user->can('chat.archives_consulter');
        }

        return $user->can('chat.consulter') && $conversation->participants->contains('id', $user->id);
    }

    public function envoyer(User $user, Conversation $conversation): bool
    {
        return ! $conversation->estArchive()
            && $user->can('chat.creer')
            && $conversation->participants->contains('id', $user->id);
    }
}
