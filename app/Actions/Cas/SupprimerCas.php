<?php

declare(strict_types=1);

namespace App\Actions\Cas;

use App\Domain\Exceptions\ActionCasRefusee;
use App\Models\Cas;
use App\Models\User;
use App\Models\Victime;
use App\Services\Journal\Journal;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/** Suppression LOGIQUE d'un cas avec motif obligatoire (RG-025, EX-CAS-08), restaurable ; aucune suppression physique. */
final class SupprimerCas
{
    public function supprimer(Cas $cas, string $motif, User $acteur): void
    {
        $motif = trim($motif);
        if ($motif === '') {
            throw ActionCasRefusee::motifObligatoire();
        }
        Gate::forUser($acteur)->authorize('delete', $cas);

        DB::transaction(function () use ($cas, $motif, $acteur): void {
            $courant = Cas::withTrashed()->whereKey($cas->getKey())->lockForUpdate()->firstOrFail();
            if ($courant->trashed()) {
                throw ActionCasRefusee::dejaSupprime();
            }
            $courant->forceFill(['motif_suppression' => mb_substr($motif, 0, 255)])->save();
            $courant->delete();
            Journal::gestion('cas', 'cas.supprime', $acteur, $courant, ['motif' => mb_substr($motif, 0, 255)]);
            $cas->setRawAttributes($courant->getAttributes(), true);
        });
    }

    public function restaurer(Cas $cas, User $acteur): void
    {
        Gate::forUser($acteur)->authorize('restore', $cas);

        DB::transaction(function () use ($cas, $acteur): void {
            $courant = Cas::withTrashed()->whereKey($cas->getKey())->lockForUpdate()->firstOrFail();
            if (! $courant->trashed()) {
                throw ActionCasRefusee::dejaSupprime();
            }
            if (Victime::withTrashed()->whereKey($courant->victime_id)->whereNotNull('deleted_at')->exists()) {
                throw ActionCasRefusee::victimeSupprimee();
            }
            $courant->restore();
            $courant->forceFill(['motif_suppression' => null])->save();
            Journal::gestion('cas', 'cas.restaure', $acteur, $courant);
            $cas->setRawAttributes($courant->getAttributes(), true);
        });
    }
}
