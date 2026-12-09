<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Cas;
use App\Models\PieceJointe;
use App\Models\User;
use App\Models\Victime;

/** Une pièce jointe suit l'autorisation de l'objet auquel elle est rattachée. */
final class PieceJointePolicy
{
    public function view(User $user, PieceJointe $piece): bool
    {
        $objet = $piece->attachable;

        return match (true) {
            $objet instanceof Victime, $objet instanceof Cas => $user->can('view', $objet),
            $objet instanceof User => $user->is($objet) || $user->can('pairs.consulter'),
            default => false,
        };
    }

    public function delete(User $user, PieceJointe $piece): bool
    {
        $objet = $piece->attachable;

        if ($objet instanceof Cas) {
            // Pièce d'un cas : l'administrateur, ou la personne qui l'a ajoutée.
            return $user->can('gererPieces', $objet) && ($user->estAdmin() || $piece->ajoute_par_id === $user->id);
        }

        return $objet instanceof Victime && $user->can('update', $objet);
    }
}
