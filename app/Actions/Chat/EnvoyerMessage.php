<?php

declare(strict_types=1);

namespace App\Actions\Chat;

use App\Domain\Enums\StatutUtilisateur;
use App\Domain\Enums\TypeConversation;
use App\Domain\Exceptions\ActionChatRefusee;
use App\Domain\Rules\ContenuMessage;
use App\Models\Cas;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use App\Notifications\NouveauMessage;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Envoi d'un message (chat interne au personnel). Texte brut chiffré en base, jamais modifiable ni supprimable (RG-031).
 * Contrôles : périmètre (404 sinon, super administrateur compris), droit d'écrire (jamais dans une archive), longueur, absence de
 * coordonnées, limite d'envoi par minute. L'expéditeur devient participant (lecture à jour) ; le responsable d'un cas aussi.
 * Notification des AUTRES personnes concernées, sans texte ni auteur, une seule tant que la précédente n'est pas lue.
 */
final class EnvoyerMessage
{
    public function handle(Conversation $conversation, User $acteur, string $texte): Message
    {
        // Périmètre d'abord (404), puis droit d'écrire (403 côté Policy, jamais atteint hors périmètre).
        if ($conversation->estArchive()) {
            throw ActionChatRefusee::archive();
        }
        abort_unless(Conversation::query()->lisiblesPar($acteur)->whereKey($conversation->getKey())->exists(), 404);
        Gate::forUser($acteur)->authorize('envoyer', $conversation);

        $texte = trim(str_replace("\r\n", "\n", $texte));
        if ($texte === '') {
            throw ActionChatRefusee::messageVide();
        }
        if (mb_strlen($texte) > ContenuMessage::MAX) {
            throw ActionChatRefusee::tropLong(ContenuMessage::MAX);
        }
        if (ContenuMessage::contientCoordonnees($texte)) {
            throw ActionChatRefusee::coordonnees();
        }
        $cle = 'chat-envoi:'.$acteur->id;
        if (! RateLimiter::attempt($cle, (int) config('besypo.messagerie.envois_par_minute', 30), static fn () => true, 60)) {
            throw ActionChatRefusee::tropRapide();
        }

        /** @var array{0: Message, 1: Collection<int, User>} $resultat */
        $resultat = DB::transaction(function () use ($conversation, $acteur, $texte): array {
            $courante = Conversation::query()->whereKey($conversation->getKey())->lockForUpdate()->firstOrFail();
            $cas = $courante->type === TypeConversation::Cas ? Cas::query()->find($courante->cas_id) : null;
            if ($courante->type === TypeConversation::Cas && $cas === null) {
                throw ActionChatRefusee::casFinal();
            }

            $maintenant = now();
            $message = new Message;
            $message->forceFill(['conversation_id' => $courante->id, 'user_id' => $acteur->id, 'de_victime' => false, 'contenu' => $texte, 'created_at' => $maintenant])->save();
            $courante->forceFill(['dernier_message_le' => $maintenant])->save();

            // Participants : l'expéditeur (lecture à jour) et, pour un cas, le pair responsable.
            $courante->participants()->syncWithoutDetaching([$acteur->id => ['dernier_lu_le' => $maintenant]]);
            if ($cas !== null) {
                $courante->participants()->syncWithoutDetaching([$cas->pair_responsable_id]);
            }

            return [$message, $this->destinataires($courante, $cas, $acteur)];
        });

        [$message, $destinataires] = $resultat;
        $cas = $conversation->type === TypeConversation::Cas ? Cas::query()->find($conversation->cas_id, ['id', 'ulid', 'numero']) : null;
        foreach ($destinataires as $destinataire) {
            if ($this->dejaPrevenu($destinataire, $conversation->ulid)) {
                continue;
            }
            $destinataire->notify(new NouveauMessage($conversation->ulid, $cas === null ? null : ['ulid' => $cas->ulid, 'numero' => $cas->numero]));
        }

        return $message;
    }

    /**
     * Personnes actives, autres que l'auteur, qui participent ET ont encore le droit de lire (un ancien pair responsable ne reçoit plus rien).
     *
     * @return Collection<int, User>
     */
    private function destinataires(Conversation $conversation, ?Cas $cas, User $auteur): Collection
    {
        $ids = DB::table('conversation_participants')->where('conversation_id', $conversation->id)->where('user_id', '!=', $auteur->id)->pluck('user_id');

        return User::query()->whereIn('users.id', $ids)->where('statut', StatutUtilisateur::Actif->value)
            ->when($cas !== null, fn ($q) => $q->where(fn ($w) => $w->role(['admin', 'super_admin'])->orWhere('users.id', $cas?->pair_responsable_id)))
            ->get();
    }

    private function dejaPrevenu(User $destinataire, string $ulid): bool
    {
        return $destinataire->unreadNotifications()->where('type', NouveauMessage::class)->where('data', 'like', '%"conversation":"'.$ulid.'"%')->exists();
    }
}
