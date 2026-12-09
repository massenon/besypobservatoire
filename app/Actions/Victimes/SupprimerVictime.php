<?php

declare(strict_types=1);

namespace App\Actions\Victimes;

use App\Domain\Exceptions\ActionVictimeRefusee;
use App\Models\Cas;
use App\Models\User;
use App\Models\Victime;
use App\Services\Journal\Journal;
use Illuminate\Support\Facades\DB;

/**
 * Suppression LOGIQUE avec motif obligatoire (RG-025, EX-VIC-08) ; les cas de la victime suivent dans la même transaction
 * (même horodatage, ce qui permet une restauration symétrique). Aucune suppression physique.
 */
final class SupprimerVictime
{
    public function supprimer(Victime $victime, string $motif, User $acteur): void
    {
        $motif = trim($motif);
        if ($motif === '') {
            throw ActionVictimeRefusee::motifObligatoire();
        }

        DB::transaction(function () use ($victime, $motif, $acteur): void {
            $courante = Victime::query()->whereKey($victime->getKey())->lockForUpdate()->firstOrFail();
            $courante->forceFill(['motif_suppression' => mb_substr($motif, 0, 255)])->save();
            $courante->delete();
            $nb = Cas::query()->where('victime_id', $courante->id)->whereNull('deleted_at')
                ->update(['deleted_at' => $courante->deleted_at, 'motif_suppression' => 'Victime supprimée']);
            Journal::gestion('victimes', 'victime.supprimee', $acteur, $courante, ['cas_supprimes' => $nb, 'motif' => mb_substr($motif, 0, 255)]);
            $victime->setRawAttributes($courante->getAttributes(), true);
        });
    }

    public function restaurer(Victime $victime, User $acteur): void
    {
        DB::transaction(function () use ($victime, $acteur): void {
            $courante = Victime::withTrashed()->whereKey($victime->getKey())->lockForUpdate()->firstOrFail();
            if (! $courante->trashed()) {
                throw ActionVictimeRefusee::transition();
            }
            $moment = $courante->deleted_at?->format('Y-m-d H:i:s');
            $courante->restore();
            $nb = 0;
            if ($moment !== null) {
                $nb = Cas::withTrashed()->where('victime_id', $courante->id)->where('deleted_at', $moment)->update(['deleted_at' => null, 'motif_suppression' => null]);
            }
            Journal::gestion('victimes', 'victime.restauree', $acteur, $courante, ['cas_restaures' => $nb]);
            $victime->setRawAttributes($courante->getAttributes(), true);
        });
    }
}
