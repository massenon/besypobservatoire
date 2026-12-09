<?php

declare(strict_types=1);

namespace App\Actions\Fortify;

use App\Models\User;
use App\Services\Journal\Journal;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Laravel\Fortify\Contracts\UpdatesUserPasswords;

/** Changement de mot de passe : mot de passe actuel requis, autres sessions invalidées. */
final class UpdateUserPassword implements UpdatesUserPasswords
{
    use MotDePasseRegles;

    /** @param array<string, mixed> $input */
    public function update(User $user, array $input): void
    {
        Validator::make($input, [
            'current_password' => ['required', 'string', 'current_password:web'],
            'password' => $this->regles(),
        ])->validate();

        $user->forceFill([
            'password' => Hash::make($input['password']),
            'remember_token' => Str::random(60),
        ])->save();

        DB::table('sessions')->where('user_id', $user->id)->where('id', '!=', session()->getId())->delete();
        session()->regenerate();

        Journal::securite('mot_de_passe.change', $user);
    }
}
