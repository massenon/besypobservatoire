<?php

declare(strict_types=1);

namespace App\Actions\Victimes;

use App\Domain\Exceptions\ActionVictimeRefusee;
use App\Models\User;
use App\Models\Victime;
use App\Services\Journal\Journal;
use Illuminate\Support\Facades\DB;

/** Modification d'une fiche. Le journal ne garde que les NOMS des champs modifiés, jamais leurs valeurs. */
final class ModifierVictime
{
    /** @param array<string, mixed> $donnees */
    public function handle(Victime $victime, array $donnees, User $acteur): Victime
    {
        return DB::transaction(function () use ($victime, $donnees, $acteur): Victime {
            $victime->fill($donnees);
            if ($victime->trancheCalculee()->estMineur() && ! Victime::peutConsulterMineurs($acteur)) {
                throw ActionVictimeRefusee::mineurNonHabilite();
            }
            $champs = array_values(array_diff(array_keys($victime->getDirty()), ['updated_at', 'nom_hash', 'telephone_hash', 'email_hash']));
            $victime->save();
            if ($champs !== [] || $victime->wasChanged()) {
                $champs = array_values(array_diff(array_keys($victime->getChanges()), ['updated_at', 'nom_hash', 'telephone_hash', 'email_hash']));
                Journal::gestion('victimes', 'victime.modifiee', $acteur, $victime, ['champs' => $champs]);
            }

            return $victime;
        });
    }
}
