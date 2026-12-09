<?php

declare(strict_types=1);

namespace App\Actions\Chat;

use App\Domain\Enums\StatutUtilisateur;
use App\Domain\Enums\TypeConversation;
use App\Domain\Exceptions\ActionChatRefusee;
use App\Domain\Rules\ContenuMessage;
use App\Models\Conversation;
use App\Models\User;
use App\Services\Journal\Journal;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Nouvelle conversation interne entre deux membres du personnel (SCR-CHT-01) : un pair écrit à un administrateur, un administrateur
 * écrit à un pair ou à un autre administrateur. Jamais pair à pair, jamais vers un compte inactif, jamais avec une victime.
 * Le sujet (150 caractères, en clair en base) est contrôlé comme un message : aucune coordonnée.
 */
final class CreerConversationInterne
{
    public const SUJET_MAX = 150;

    public function __construct(private readonly EnvoyerMessage $envoyer) {}

    public function handle(User $acteur, User $destinataire, string $sujet, string $premierMessage): Conversation
    {
        abort_unless($acteur->can('chat.creer'), 403);
        $sujet = trim($sujet);
        if ($sujet === '' || mb_strlen($sujet) > self::SUJET_MAX) {
            throw ActionChatRefusee::sujetObligatoire();
        }
        if (ContenuMessage::contientCoordonnees($sujet)) {
            throw ActionChatRefusee::coordonnees();
        }
        $cible = User::query()->whereKey($destinataire->getKey())->where('statut', StatutUtilisateur::Actif->value)->first();
        if ($cible === null || $cible->id === $acteur->id || (! $acteur->estAdmin() && ! $cible->estAdmin())) {
            throw ActionChatRefusee::destinataireInvalide();
        }
        // Le premier message est contrôlé AVANT toute création : un refus ne laisse pas de conversation vide.
        $texte = trim($premierMessage);
        if ($texte === '') {
            throw ActionChatRefusee::messageVide();
        }
        if (mb_strlen($texte) > ContenuMessage::MAX) {
            throw ActionChatRefusee::tropLong(ContenuMessage::MAX);
        }
        if (ContenuMessage::contientCoordonnees($texte)) {
            throw ActionChatRefusee::coordonnees();
        }
        $cle = 'chat-conversation:'.$acteur->id;
        if (! RateLimiter::attempt($cle, (int) config('besypo.messagerie.conversations_par_heure', 10), static fn () => true, 3600)) {
            throw ActionChatRefusee::tropRapide();
        }

        $conversation = DB::transaction(function () use ($acteur, $cible, $sujet): Conversation {
            $c = new Conversation;
            $c->forceFill(['type' => TypeConversation::Interne, 'sujet' => $sujet])->save();
            $c->participants()->attach([$acteur->id => ['dernier_lu_le' => now()], $cible->id => ['dernier_lu_le' => null]]);

            return $c;
        });
        $this->envoyer->handle($conversation, $acteur, $texte);
        Journal::gestion('chat', 'conversation.creee', $acteur, $conversation, ['type' => 'interne']);

        return $conversation->fresh() ?? $conversation;
    }
}
