<?php

declare(strict_types=1);

namespace App\Actions\Pairs;

use App\Domain\Enums\StatutUtilisateur;
use App\Models\Invitation;
use App\Models\User;
use App\Services\Journal\Journal;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/** Première connexion : mot de passe choisi + engagement de confidentialité (version et date stockées) puis compte actif. Jeton à usage unique. */
final class AccepterInvitation
{
    public static function trouver(string $jeton): ?Invitation
    {
        $invitation = Invitation::query()->with('user')->where('jeton_hash', hash('sha256', $jeton))->first();
        if ($invitation === null || ! $invitation->estValide()) {
            return null;
        }
        $user = $invitation->user;
        if ($user->statut !== StatutUtilisateur::EnAttente || $user->password !== null || $user->trashed()) {
            return null;
        }

        return $invitation;
    }

    /** @return bool false si le lien n'est plus valable (consommé entre-temps). */
    public function handle(string $jeton, string $motDePasse): bool
    {
        $user = DB::transaction(function () use ($jeton, $motDePasse): ?User {
            $invitation = Invitation::query()->where('jeton_hash', hash('sha256', $jeton))->lockForUpdate()->first();
            if ($invitation === null || ! $invitation->estValide()) {
                return null;
            }
            $user = User::query()->whereKey($invitation->user_id)->lockForUpdate()->first();
            if ($user === null || $user->statut !== StatutUtilisateur::EnAttente || $user->password !== null) {
                return null;
            }
            $user->forceFill([
                'password' => Hash::make($motDePasse),
                'statut' => StatutUtilisateur::Actif,
                'email_verified_at' => now(),
                'engagement_version' => (string) config('besypo.engagement.version'),
                'engagement_accepte_le' => now(),
            ])->save();
            $invitation->forceFill(['utilise_le' => now()])->save();

            return $user;
        });

        if ($user === null) {
            return false;
        }
        Journal::securite('invitation.acceptee', $user);

        return true;
    }
}
