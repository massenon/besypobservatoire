<?php

declare(strict_types=1);

namespace App\Actions\Chat;

use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use App\Notifications\NouveauMessage;
use Illuminate\Support\Facades\DB;

/**
 * Accusé de lecture : l'utilisateur voit la conversation (périmètre déjà vérifié par l'appelant). Met à jour sa date de dernière
 * lecture, l'accusé des messages reçus (`lu_le`) et marque lue sa notification de nouveau message pour cette conversation.
 * Un administrateur ou un pair qui lit une conversation de cas pour la première fois en devient participant (compteur de non-lus).
 */
final class MarquerConversationLue
{
    public function handle(Conversation $conversation, User $lecteur): void
    {
        $maintenant = now();
        $existe = DB::table('conversation_participants')->where('conversation_id', $conversation->id)->where('user_id', $lecteur->id)->exists();
        if ($existe) {
            DB::table('conversation_participants')->where('conversation_id', $conversation->id)->where('user_id', $lecteur->id)->update(['dernier_lu_le' => $maintenant]);
        } else {
            DB::table('conversation_participants')->insertOrIgnore(['conversation_id' => $conversation->id, 'user_id' => $lecteur->id, 'dernier_lu_le' => $maintenant]);
        }

        // Accusé de lecture des messages reçus (mise à jour de masse : seul l'accusé évolue, jamais le contenu).
        Message::query()->where('conversation_id', $conversation->id)->where('user_id', '!=', $lecteur->id)->whereNull('lu_le')->toBase()->update(['lu_le' => $maintenant]);

        $lecteur->unreadNotifications()->where('type', NouveauMessage::class)->where('data', 'like', '%"conversation":"'.$conversation->ulid.'"%')->update(['read_at' => $maintenant]);
    }
}
