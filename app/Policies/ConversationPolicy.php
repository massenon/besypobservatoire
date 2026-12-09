<?php

declare(strict_types=1);

namespace App\Policies;

use App\Domain\Enums\TypeConversation;
use App\Models\Cas;
use App\Models\Conversation;
use App\Models\User;

/**
 * Chat INTERNE au personnel (D-06, D-48). Une conversation interne n'est lisible que de ses participants ; la conversation d'un cas
 * l'est de quiconque voit le cas (pair responsable, administrateurs ; mineur : habilitation exigée) ; l'archive importée n'est
 * lisible que des administrateurs habilités, en lecture seule, et n'accepte jamais de message. Les vérifications passent par des
 * requêtes d'existence (jamais de relation chargée : pas de N+1, pas de donnée périmée).
 * Attention : le Gate::before du super administrateur lève toute policy : les composants appliquent donc AUSSI le périmètre
 * par la requête (`Conversation::lisiblesPar`), qui, elle, n'a pas d'exception.
 */
final class ConversationPolicy
{
    public function view(User $user, Conversation $conversation): bool
    {
        if ($conversation->estArchive()) {
            return $user->can('chat.archives_consulter');
        }

        return $user->can('chat.consulter') && $this->dansLePerimetre($user, $conversation);
    }

    public function envoyer(User $user, Conversation $conversation): bool
    {
        return ! $conversation->estArchive()
            && $user->can('chat.creer')
            && $this->view($user, $conversation);
    }

    /** Masquer ou rétablir un message : administrateurs, dans une conversation qu'ils peuvent lire. */
    public function masquer(User $user, Conversation $conversation): bool
    {
        return $user->estAdmin() && ! $conversation->estArchive() && $this->view($user, $conversation);
    }

    private function dansLePerimetre(User $user, Conversation $conversation): bool
    {
        return match ($conversation->type) {
            TypeConversation::Interne => $conversation->participants()->where('users.id', $user->id)->exists(),
            TypeConversation::Cas => $conversation->cas_id !== null && Cas::query()->visiblePar($user)->whereKey($conversation->cas_id)->exists(),
            TypeConversation::ArchiveVictime => false,
        };
    }
}
