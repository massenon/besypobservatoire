<?php

declare(strict_types=1);

namespace App\Actions\Pairs;

use App\Models\User;
use App\Services\Journal\Journal;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Remise à zéro de la 2FA d'un pair qui a perdu son appareil. Coupe ses sessions ; le pair la reconfigure à sa prochaine connexion. */
final class ReinitialiserDoubleFacteurPair
{
    public function handle(User $pair, User $acteur): void
    {
        $pair->forceFill(['two_factor_secret' => null, 'two_factor_recovery_codes' => null, 'two_factor_confirmed_at' => null, 'remember_token' => Str::random(60)])->save();
        DB::table('sessions')->where('user_id', $pair->id)->delete();
        Journal::gestion('pairs', 'pair.double_facteur_reinitialise', $acteur, $pair);
    }
}
