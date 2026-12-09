<?php

declare(strict_types=1);

namespace App\Actions\Victimes;

use App\Domain\Enums\MoyenRecueil;
use App\Domain\Enums\StatutUtilisateur;
use App\Domain\Enums\TypeTexteConsentement;
use App\Domain\Exceptions\ActionVictimeRefusee;
use App\Models\Consentement;
use App\Models\TexteConsentement;
use App\Models\User;
use App\Models\Victime;
use App\Notifications\ConsentementRetire;
use App\Services\Journal\Journal;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/** Consentement en ajout seul (RG-015) : un nouveau recueil ou un retrait est une nouvelle ligne ; le drapeau de la fiche suit la dernière. */
final class GererConsentement
{
    public function recueillir(Victime $victime, MoyenRecueil $moyen, bool $partage, bool $sensibles, User $acteur): Consentement
    {
        return DB::transaction(function () use ($victime, $moyen, $partage, $sensibles, $acteur): Consentement {
            $courante = Victime::query()->whereKey($victime->getKey())->lockForUpdate()->firstOrFail();
            $mineur = $courante->estMineur();
            $texte = TexteConsentement::query()->actifPour($mineur ? TypeTexteConsentement::Mineur : TypeTexteConsentement::Standard)->first();
            if ($texte === null) {
                throw ActionVictimeRefusee::texteConsentementAbsent();
            }
            $ligne = new Consentement;
            $ligne->forceFill([
                'victime_id' => $courante->id, 'texte_id' => $texte->id, 'accorde' => true, 'partage_autorise' => $partage,
                'donnees_sensibles_autorise' => $sensibles && ! $mineur, 'moyen_recueil' => $moyen, 'recueilli_par_id' => $acteur->id, 'recueilli_le' => now(),
            ])->save();
            $courante->forceFill(['consentement_actif' => true])->save();
            Journal::gestion('victimes', 'victime.consentement_recueilli', $acteur, $courante, ['texte_version' => $texte->version]);
            $victime->consentement_actif = true;

            return $ligne;
        });
    }

    public function retirer(Victime $victime, User $acteur): void
    {
        DB::transaction(function () use ($victime, $acteur): void {
            $courante = Victime::query()->whereKey($victime->getKey())->lockForUpdate()->firstOrFail();
            $dernier = $courante->consentements()->reorder()->latest('recueilli_le')->latest('id')->first();
            if ($dernier === null || ! $dernier->accorde) {
                throw ActionVictimeRefusee::transition();
            }
            $ligne = new Consentement;
            $ligne->forceFill([
                'victime_id' => $courante->id, 'texte_id' => $dernier->texte_id, 'accorde' => false, 'partage_autorise' => false,
                'donnees_sensibles_autorise' => false, 'moyen_recueil' => $dernier->moyen_recueil, 'recueilli_par_id' => $acteur->id, 'recueilli_le' => now(),
            ])->save();
            $courante->forceFill(['consentement_actif' => false])->save();
            Journal::gestion('victimes', 'victime.consentement_retire', $acteur, $courante);

            // Le message à l'admin (traitement des droits) ne contient que le code ; jamais d'identité, jamais pour un mineur nommé.
            $admins = User::query()->role(['admin', 'super_admin'])->where('statut', StatutUtilisateur::Actif->value)->get();
            Notification::send($admins, new ConsentementRetire($courante->ulid, $courante->estMineur() ? null : $courante->code));
            $victime->consentement_actif = false;
        });
    }
}
