<?php

declare(strict_types=1);

namespace App\Actions\Fortify;

use App\Models\User;
use App\Services\Journal\Journal;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Laravel\Fortify\Contracts\ResetsUserPasswords;

/**
 * Réinitialisation après lien à jeton (haché, 60 min, usage unique : le broker supprime le jeton à l'usage).
 * Invalide toutes les sessions du compte, renouvelle remember_token et remet à zéro le compteur d'échecs.
 */
final class ResetUserPassword implements ResetsUserPasswords
{
    use MotDePasseRegles;

    /** @param array<string, mixed> $input */
    public function reset(User $user, array $input): void
    {
        Validator::make($input, ['password' => $this->regles()])->validate();

        $user->forceFill([
            'password' => Hash::make($input['password']),
            'remember_token' => Str::random(60),
            'connexions_echouees' => 0,
            'verrouille_jusqua' => null,
        ])->save();

        DB::table('sessions')->where('user_id', $user->id)->delete();

        Journal::securite('mot_de_passe.reinitialise', $user);
    }
}
