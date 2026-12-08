<?php

declare(strict_types=1);

namespace App\Services\ImportLegacy\Importeurs;

use App\Domain\Enums\GraviteAnomalie;
use App\Domain\Enums\TypeConversation;
use App\Models\Conversation;
use App\Models\Message;
use App\Services\ImportLegacy\ContexteImport;
use App\Services\ImportLegacy\Normaliseur;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * `chat_message` vers `conversations` (type `archive_victime`) et `messages`. Les identifiants du legacy sont de deux espaces
 * mélangés (admin / profil) : l'expéditeur est reconnu parmi les admins, le destinataire parmi les profils (ou l'inverse).
 * Les conversations importées sont lisibles des administrateurs seuls et ne sont jamais réutilisées comme canal actif (D-06).
 */
final class ChatImporteur extends Importeur
{
    public function table(): string
    {
        return 'chat_message';
    }

    protected function cle(): string
    {
        return 'chat_message_id';
    }

    protected function modele(): string
    {
        return Message::class;
    }

    protected function colonnesAttendues(): array
    {
        return ['chat_message_id', 'from_user_id', 'to_user_id', 'chat_message', 'status', 'chat_time'];
    }

    protected function attributs(ContexteImport $ctx, array $ligne, int $id, ?Model $existant): ?array
    {
        $deVictime = false;
        $personnel = $ctx->modeleId('admin', $ligne['from_user_id'] ?? null);
        $victime = $ctx->modeleId('profile', $ligne['to_user_id'] ?? null);
        if ($personnel === null || $victime === null) {
            $personnel = $ctx->modeleId('admin', $ligne['to_user_id'] ?? null);
            $victime = $ctx->modeleId('profile', $ligne['from_user_id'] ?? null);
            $deVictime = true;
        }
        if ($personnel === null || $victime === null) {
            $ctx->anomalie($this->table(), $id, 'chat_participants_inconnus', GraviteAnomalie::Avertissement, 'Participants du message non reconnus : ignoré.', ['from_user_id', 'to_user_id']);

            return null;
        }

        $texte = Normaliseur::texteLibre($ligne['chat_message'] ?? null);
        if ($texte === null) {
            $ctx->anomalie($this->table(), $id, 'champ_vide', GraviteAnomalie::Info, 'Message vide : ignoré.', ['chat_message']);

            return null;
        }
        if ($ctx->anonymise) {
            $texte = $ctx->anonymiseur->texte('chat', $id, mb_strlen($texte));
        }

        $date = Normaliseur::date($ligne['chat_time'] ?? null);
        if ($date === null) {
            $date = now();
            $ctx->anomalie($this->table(), $id, 'date_invalide', GraviteAnomalie::Avertissement, 'Date du message invalide : date d\'import utilisée.', ['chat_time']);
        }

        return [
            'conversation_id' => $this->conversation($ctx, $personnel, $victime),
            'user_id' => $deVictime ? null : $personnel,
            'de_victime' => $deVictime,
            'contenu' => $texte,
            'lu_le' => (string) ($ligne['status'] ?? '0') === '1' ? $date : null,
            'legacy_id' => $id,
            'created_at' => $date,
        ];
    }

    protected function apresEnregistrement(ContexteImport $ctx, array $ligne, Model $modele, bool $cree): void
    {
        if ($modele instanceof Message && $modele->created_at !== null) {
            DB::table('conversations')->where('id', $modele->conversation_id)
                ->where(fn ($q) => $q->whereNull('dernier_message_le')->orWhere('dernier_message_le', '<', $modele->created_at))
                ->update(['dernier_message_le' => $modele->created_at]);
        }
    }

    private function conversation(ContexteImport $ctx, int $personnelId, int $victimeId): int
    {
        $cle = $personnelId.':'.$victimeId;
        if (isset($ctx->conversations[$cle])) {
            return $ctx->conversations[$cle];
        }
        $conversation = Conversation::query()->archives()->where('victime_id', $victimeId)
            ->whereHas('participants', fn (Builder $q) => $q->where('users.id', $personnelId))->first();
        if ($conversation === null) {
            $conversation = new Conversation;
            $conversation->forceFill(['type' => TypeConversation::ArchiveVictime, 'victime_id' => $victimeId])->save();
            $conversation->participants()->attach($personnelId);
            $ctx->enregistrerDerive('conversation', 'conversations', $conversation->id);
        }

        return $ctx->conversations[$cle] = $conversation->id;
    }
}
