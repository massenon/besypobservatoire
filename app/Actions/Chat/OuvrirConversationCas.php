<?php

declare(strict_types=1);

namespace App\Actions\Chat;

use App\Domain\Enums\TypeConversation;
use App\Models\Cas;
use App\Models\Conversation;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Conversation INTERNE d'un cas (onglet « Messages » de la fiche) : une seule par cas (unicité en base), créée au premier message.
 * Réservée au personnel qui voit le cas (CasPolicy : pair responsable, administrateurs ; mineur : habilitation). Jamais la victime.
 */
final class OuvrirConversationCas
{
    public function handle(Cas $cas, User $acteur): Conversation
    {
        Gate::forUser($acteur)->authorize('view', $cas);
        // Le Gate::before du super administrateur lève la policy : le périmètre est aussi tenu par la requête.
        abort_unless(Cas::query()->visiblePar($acteur)->whereKey($cas->getKey())->exists(), 404);

        $existante = Conversation::query()->where('cas_id', $cas->id)->first();
        if ($existante !== null) {
            return $existante;
        }

        try {
            return DB::transaction(function () use ($cas): Conversation {
                $conversation = new Conversation;
                $conversation->forceFill(['type' => TypeConversation::Cas, 'cas_id' => $cas->id, 'sujet' => null])->save();

                return $conversation;
            });
        } catch (UniqueConstraintViolationException) {
            return Conversation::query()->where('cas_id', $cas->id)->firstOrFail();
        }
    }
}
