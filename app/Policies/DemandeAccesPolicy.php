<?php

declare(strict_types=1);

namespace App\Policies;

use App\Domain\Enums\DecisionDemande;
use App\Models\DemandeAcces;
use App\Models\User;

/** Les demandes d'inscription sont réservées aux administrateurs (permission `pairs.approuver`). Jamais sa propre demande. */
final class DemandeAccesPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('pairs.approuver');
    }

    public function traiter(User $user, DemandeAcces $demande): bool
    {
        return $user->can('pairs.approuver')
            && $demande->decision === DecisionDemande::EnAttente
            && $demande->user_id !== $user->id;
    }

    /** Rouvrir une demande refusée : réservé aux administrateurs, jamais pour sa propre demande. */
    public function reautoriser(User $user, DemandeAcces $demande): bool
    {
        return $user->can('pairs.approuver')
            && $demande->decision === DecisionDemande::Refusee
            && $demande->user_id !== $user->id;
    }
}
