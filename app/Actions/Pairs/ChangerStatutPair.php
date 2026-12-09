<?php

declare(strict_types=1);

namespace App\Actions\Pairs;

use App\Domain\Enums\StatutCas;
use App\Domain\Enums\StatutUtilisateur;
use App\Domain\Exceptions\ActionPairRefusee;
use App\Domain\Rules\CycleVieCompte;
use App\Models\Cas;
use App\Models\Invitation;
use App\Models\User;
use App\Models\Victime;
use App\Notifications\StatutCompteModifie;
use App\Services\Journal\Journal;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Suspension, réactivation, archivage et restauration d'un pair (RG-002, RG-013). Transactionnel (verrou sur le compte).
 * Suspendre ou archiver coupe immédiatement les sessions ; l'archivage est refusé tant que des dossiers restent rattachés.
 */
final class ChangerStatutPair
{
    public function suspendre(User $pair, User $acteur, ?string $motif = null): void
    {
        $this->changer($pair, $acteur, StatutUtilisateur::Suspendu, 'pair.suspendu', $motif);
    }

    public function reactiver(User $pair, User $acteur): void
    {
        $this->changer($pair, $acteur, StatutUtilisateur::Actif, 'pair.reactive');
    }

    public function archiver(User $pair, User $acteur, ?string $motif = null): void
    {
        $this->changer($pair, $acteur, StatutUtilisateur::Archive, 'pair.archive', $motif);
    }

    public function restaurer(User $pair, User $acteur): void
    {
        $this->changer($pair, $acteur, StatutUtilisateur::Actif, 'pair.restaure');
    }

    private function changer(User $pair, User $acteur, StatutUtilisateur $vers, string $evenement, ?string $motif = null): void
    {
        $de = DB::transaction(function () use ($pair, $acteur, $vers): StatutUtilisateur {
            if ($pair->is($acteur)) {
                throw ActionPairRefusee::transition();
            }
            $courant = User::query()->whereKey($pair->getKey())->lockForUpdate()->firstOrFail();
            $invite = $courant->statut === StatutUtilisateur::EnAttente && $courant->password === null;
            if (! CycleVieCompte::transitionPossible($courant->statut, $vers, $invite)) {
                throw ActionPairRefusee::transition();
            }
            if ($vers === StatutUtilisateur::Archive) {
                $cas = Cas::query()->where('pair_responsable_id', $courant->id)->whereIn('statut', StatutCas::valeursNonFinales())->count();
                $victimes = Victime::query()->where('pair_referent_id', $courant->id)->count();
                if ($cas > 0 || $victimes > 0) {
                    throw ActionPairRefusee::archivageBloque($cas, $victimes);
                }
            }

            $de = $courant->statut;
            $courant->forceFill(['statut' => $vers, 'remember_token' => Str::random(60)])->save();
            if ($vers !== StatutUtilisateur::Actif) {
                DB::table('sessions')->where('user_id', $courant->id)->delete();
            }
            if ($vers === StatutUtilisateur::Archive) {
                Invitation::query()->where('user_id', $courant->id)->whereNull('utilise_le')->update(['utilise_le' => now()]);
            }

            return $de;
        });

        $pair->refresh();
        try {
            $pair->notify(new StatutCompteModifie($vers, $evenement === 'pair.restaure'));
        } catch (\Throwable $e) {
            report($e); // une panne de messagerie ne doit pas défaire le changement de statut
        }
        Journal::gestion('pairs', $evenement, $acteur, $pair, ['de' => $de->value, 'vers' => $vers->value, 'motif' => $motif !== null && trim($motif) !== '' ? mb_substr(trim($motif), 0, 255) : null]);
    }
}
