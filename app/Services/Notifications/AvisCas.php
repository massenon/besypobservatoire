<?php

declare(strict_types=1);

namespace App\Services\Notifications;

use App\Domain\Enums\StatutUtilisateur;
use App\Models\Cas;
use App\Models\User;
use App\Notifications\CasDeclare;
use App\Notifications\CasTermine;
use App\Notifications\SuiviAjoute;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Notifications liées aux cas (catalogue NOTIFICATIONS §2). Envoyées APRÈS validation de la transaction en cours, jamais à l'acteur
 * lui-même, aux seules personnes actives qui voient le cas (pair responsable, administrateurs). Contenu : numéro de cas et lien.
 */
final class AvisCas
{
    public function declare(Cas $cas, User $acteur): void
    {
        $ulid = $cas->ulid;
        $numero = $cas->numero;
        DB::afterCommit(function () use ($ulid, $numero, $acteur): void {
            Notification::send($this->administrateurs($acteur), new CasDeclare($ulid, $numero));
        });
    }

    /** Cas passé à un statut final, ou rouvert : le pair responsable et les administrateurs, sauf l'acteur. */
    public function termine(Cas $cas, User $acteur, bool $reouvert): void
    {
        $ulid = $cas->ulid;
        $numero = $cas->numero;
        $statut = $cas->statut->libelle();
        $responsableId = $cas->pair_responsable_id;
        DB::afterCommit(function () use ($ulid, $numero, $statut, $responsableId, $acteur, $reouvert): void {
            $destinataires = $this->administrateurs($acteur);
            $responsable = $responsableId !== $acteur->id ? $this->pairActif($responsableId) : null;
            if ($responsable !== null) {
                $destinataires->push($responsable);
            }
            Notification::send($destinataires->unique('id')->values(), new CasTermine($ulid, $numero, $statut, $reouvert));
        });
    }

    /** Suivi ajouté par un autre acteur (un administrateur) : le pair responsable seulement. */
    public function suivi(Cas $cas, User $acteur): void
    {
        if ($cas->pair_responsable_id === $acteur->id) {
            return;
        }
        $ulid = $cas->ulid;
        $numero = $cas->numero;
        $responsableId = $cas->pair_responsable_id;
        DB::afterCommit(function () use ($ulid, $numero, $responsableId): void {
            $responsable = $this->pairActif($responsableId);
            if ($responsable !== null) {
                $responsable->notify(new SuiviAjoute($ulid, $numero));
            }
        });
    }

    /** @return Collection<int, User> */
    public function administrateurs(?User $sauf = null): Collection
    {
        return User::query()->role(['admin', 'super_admin'])->where('statut', StatutUtilisateur::Actif->value)
            ->when($sauf !== null, fn ($q) => $q->where('users.id', '!=', $sauf?->id))->get();
    }

    private function pairActif(int $id): ?User
    {
        return User::query()->role('pair')->where('statut', StatutUtilisateur::Actif->value)->whereKey($id)->first();
    }
}
