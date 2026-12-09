<?php

declare(strict_types=1);

namespace App\Actions\Cas;

use App\Domain\Enums\StatutCas;
use App\Domain\Exceptions\ActionCasRefusee;
use App\Models\Cas;
use App\Models\User;

/** Réouverture d'un cas clos (clos -> en_cours) : administrateur uniquement, motif obligatoire. */
final class RouvrirCas
{
    public function __construct(private readonly ChangerStatutCas $statut) {}

    public function handle(Cas $cas, User $acteur, string $motif): Cas
    {
        if (! $acteur->estAdmin()) {
            throw ActionCasRefusee::reouvertureReservee();
        }

        return $this->statut->handle($cas, StatutCas::EnCours, $acteur, $motif);
    }
}
