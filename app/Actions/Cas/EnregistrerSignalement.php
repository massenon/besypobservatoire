<?php

declare(strict_types=1);

namespace App\Actions\Cas;

use App\Domain\Exceptions\ActionCasRefusee;
use App\Models\Cas;
use App\Models\User;
use App\Services\Journal\Journal;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Rubrique « signalement effectué » (PROPOSITION_MINEURS §3) : simple TRACE (date, autorité, référence, auteur), chiffrée,
 * réservée aux administrateurs. Aucune obligation, aucun délai ni rappel n'est codé : ils dépendent de l'avis du juriste.
 */
final class EnregistrerSignalement
{
    /** @param array{date: string, autorite: string, reference?: ?string} $donnees */
    public function handle(Cas $cas, array $donnees, User $acteur): void
    {
        Gate::forUser($acteur)->authorize('signaler', $cas);
        $autorite = mb_substr(trim($donnees['autorite']), 0, 150);
        $reference = trim((string) ($donnees['reference'] ?? ''));
        if ($autorite === '' || strtotime($donnees['date']) === false || $donnees['date'] > now()->format('Y-m-d')) {
            throw new ActionCasRefusee('Indiquez l\'autorité saisie et une date de signalement valide (pas dans le futur).');
        }

        DB::transaction(function () use ($cas, $donnees, $acteur, $autorite, $reference): void {
            $courant = Cas::query()->whereKey($cas->getKey())->lockForUpdate()->firstOrFail();
            $courant->forceFill(['signalement' => array_filter([
                'date' => $donnees['date'],
                'autorite' => $autorite,
                'reference' => $reference === '' ? null : mb_substr($reference, 0, 100),
                'par' => $acteur->ulid,
            ], static fn ($v) => $v !== null)])->save();
            Journal::gestion('cas', 'cas.signalement_enregistre', $acteur, $courant);
            $cas->setRawAttributes($courant->getAttributes(), true);
        });
    }
}
