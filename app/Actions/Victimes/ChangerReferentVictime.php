<?php

declare(strict_types=1);

namespace App\Actions\Victimes;

use App\Domain\Enums\StatutUtilisateur;
use App\Domain\Exceptions\ActionPairRefusee;
use App\Domain\Exceptions\ActionVictimeRefusee;
use App\Models\Cas;
use App\Models\User;
use App\Models\Victime;
use App\Services\Journal\Journal;
use Illuminate\Support\Facades\DB;

/** Changement de pair référent par un administrateur : la victime et ses cas passent ensemble (aucun cas orphelin du périmètre). */
final class ChangerReferentVictime
{
    public function handle(Victime $victime, User $cible, User $acteur): void
    {
        DB::transaction(function () use ($victime, $cible, $acteur): void {
            $courante = Victime::withTrashed()->whereKey($victime->getKey())->lockForUpdate()->firstOrFail();
            $destinataire = User::query()->whereKey($cible->getKey())->lockForUpdate()->firstOrFail();
            if (! $destinataire->estPair() || $destinataire->statut !== StatutUtilisateur::Actif || $destinataire->id === $courante->pair_referent_id) {
                throw ActionPairRefusee::cibleInvalide();
            }
            if ($courante->estMineur() && ! Victime::peutConsulterMineurs($destinataire)) {
                throw ActionVictimeRefusee::mineurNonHabilite();
            }
            $ancien = $courante->pair_referent_id;
            $courante->forceFill(['pair_referent_id' => $destinataire->id])->save();
            // Un cas attribué à un autre pair par un administrateur (D-45) reste chez ce pair : seuls les cas du référent sortant suivent.
            Cas::withTrashed()->where('victime_id', $courante->id)->where('pair_responsable_id', $ancien)->update(['pair_responsable_id' => $destinataire->id]);
            Journal::gestion('victimes', 'victime.referent_change', $acteur, $courante, ['de_id' => $ancien, 'vers_ulid' => $destinataire->ulid]);
        });
        $victime->refresh();
    }
}
