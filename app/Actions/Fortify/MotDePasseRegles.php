<?php

declare(strict_types=1);

namespace App\Actions\Fortify;

use Illuminate\Validation\Rules\Password;

/** Règles de mot de passe communes : définies dans AppServiceProvider (Password::defaults). */
trait MotDePasseRegles
{
    /** @return array<int, mixed> */
    protected function regles(): array
    {
        return ['required', 'string', 'confirmed', Password::default()];
    }
}
