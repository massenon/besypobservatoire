<?php

declare(strict_types=1);

namespace App\Actions\Pairs;

use App\Models\User;
use App\Services\Journal\Journal;

/** Attestation (ou retrait) de la formation « mineurs » : sans elle, un pair n'accède à aucun dossier de mineur (PROPOSITION_MINEURS §4, §7). */
final class EnregistrerFormationMineurs
{
    public function valider(User $pair, User $acteur): void
    {
        $pair->forceFill(['formation_mineurs_validee_le' => now()])->save();
        Journal::gestion('pairs', 'pair.formation_mineurs_validee', $acteur, $pair);
    }

    public function retirer(User $pair, User $acteur): void
    {
        $pair->forceFill(['formation_mineurs_validee_le' => null])->save();
        Journal::gestion('pairs', 'pair.formation_mineurs_retiree', $acteur, $pair);
    }
}
