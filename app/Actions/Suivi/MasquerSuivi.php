<?php

declare(strict_types=1);

namespace App\Actions\Suivi;

use App\Domain\Exceptions\ActionCasRefusee;
use App\Models\SuiviCas;
use App\Models\User;
use App\Services\Journal\Journal;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Masquage d'un suivi par un administrateur, avec motif (RG-023). Le contenu n'est jamais détruit : le suivi reste en base
 * et peut être rétabli. Seuls `masque` et `motif_masquage` changent (le modèle refuse toute autre modification).
 */
final class MasquerSuivi
{
    public function masquer(SuiviCas $suivi, string $motif, User $acteur): void
    {
        $motif = trim($motif);
        if ($motif === '') {
            throw ActionCasRefusee::motifObligatoire();
        }
        $this->appliquer($suivi, true, mb_substr($motif, 0, 255), $acteur);
    }

    public function retablir(SuiviCas $suivi, User $acteur): void
    {
        $this->appliquer($suivi, false, null, $acteur);
    }

    private function appliquer(SuiviCas $suivi, bool $masque, ?string $motif, User $acteur): void
    {
        $cas = $suivi->cas;
        Gate::forUser($acteur)->authorize('masquerSuivi', $cas);

        DB::transaction(function () use ($suivi, $masque, $motif, $acteur, $cas): void {
            $courant = SuiviCas::query()->whereKey($suivi->getKey())->lockForUpdate()->firstOrFail();
            if ($courant->masque === $masque) {
                throw ActionCasRefusee::dejaSupprime();
            }
            $courant->forceFill(['masque' => $masque, 'motif_masquage' => $motif])->save();
            Journal::gestion('cas', $masque ? 'cas.suivi_masque' : 'cas.suivi_retabli', $acteur, $cas, ['suivi' => $courant->ulid]);
        });
    }
}
