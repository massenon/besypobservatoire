<?php

declare(strict_types=1);

namespace App\Services\Securite;

use App\Models\User;

/** Lit la politique de session (verrouillage, expiration, durée absolue, « se souvenir ») selon le rôle. */
final class PolitiqueSession
{
    private function profil(User $user): array
    {
        return config($user->estAdmin() ? 'besypo.session.admin' : 'besypo.session.pair');
    }

    public function delaiVerrouillage(User $user): int
    {
        return (int) $this->profil($user)['lock_after'];
    }

    public function delaiExpiration(User $user): int
    {
        return (int) $this->profil($user)['lifetime'];
    }

    public function dureeAbsolue(User $user): int
    {
        return (int) $this->profil($user)['absolute'];
    }

    public function dureeRememberMinutes(User $user): int
    {
        return (int) $this->profil($user)['remember_minutes'];
    }
}
