<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Domain\Enums\DecisionDemande;
use App\Domain\Enums\RoleUtilisateur;
use App\Domain\Enums\StatutUtilisateur;
use App\Models\DemandeAcces;
use App\Models\User;
use App\Notifications\NouvelleDemandeInscription;
use App\Services\Journal\Journal;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/** Confirme l'adresse e-mail d'une demande puis prévient les administrateurs (une seule fois). */
final class VerifierEmailInscription
{
    public function handle(User $user): void
    {
        $prevenir = DB::transaction(function () use ($user): bool {
            $demande = DemandeAcces::query()->where('user_id', $user->id)->lockForUpdate()->first();
            if ($demande === null || $demande->decision !== DecisionDemande::EnAttente) {
                return false;
            }

            if ($user->email_verified_at === null) {
                $user->forceFill(['email_verified_at' => now()])->save();
            }
            if ($demande->notifiee_le !== null) {
                return false;
            }
            $demande->forceFill(['notifiee_le' => now()])->save();

            return true;
        });

        Journal::securite('inscription.email_verifie', $user);

        if ($prevenir) {
            Notification::send($this->administrateurs(), new NouvelleDemandeInscription);
        }
    }

    /** @return Collection<int, User> */
    private function administrateurs(): Collection
    {
        return User::query()
            ->where('statut', StatutUtilisateur::Actif->value)
            ->role([RoleUtilisateur::Admin->value, RoleUtilisateur::SuperAdmin->value])
            ->get();
    }
}
