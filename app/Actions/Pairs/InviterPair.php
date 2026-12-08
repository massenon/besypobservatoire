<?php

declare(strict_types=1);

namespace App\Actions\Pairs;

use App\Domain\Enums\StatutUtilisateur;
use App\Domain\Exceptions\ActionPairRefusee;
use App\Models\Invitation;
use App\Models\User;
use App\Notifications\InvitationPair;
use App\Services\Journal\Journal;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Émet (ou réémet) l'invitation d'un compte créé par un administrateur. Les invitations précédentes sont invalidées.
 * Seul le SHA-256 du jeton est conservé ; le jeton part uniquement dans l'e-mail.
 */
final class InviterPair
{
    public const HEURES = 72;

    public function handle(User $pair, User $acteur, bool $renvoi = false): void
    {
        if ($pair->statut !== StatutUtilisateur::EnAttente || $pair->password !== null) {
            throw ActionPairRefusee::invitationImpossible();
        }

        $jeton = Str::random(48);
        DB::transaction(function () use ($pair, $acteur, $jeton): void {
            Invitation::query()->where('user_id', $pair->id)->whereNull('utilise_le')->update(['utilise_le' => now()]);
            $invitation = new Invitation;
            $invitation->forceFill([
                'user_id' => $pair->id,
                'jeton_hash' => hash('sha256', $jeton),
                'expire_le' => now()->addHours(self::HEURES),
                'cree_par_id' => $acteur->id,
            ])->save();
        });

        Journal::gestion('pairs', $renvoi ? 'pair.invitation_renvoyee' : 'pair.invitation_envoyee', $acteur, $pair);
        $pair->notify(new InvitationPair($jeton, self::HEURES));
    }
}
