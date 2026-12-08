<?php

declare(strict_types=1);

namespace App\Services\Securite;

use App\Models\User;
use App\Services\Parametres\Parametres;

/**
 * Lit la politique de session (verrouillage, expiration, durée absolue, « se souvenir ») selon le rôle.
 * Le délai de verrouillage sur inactivité est réglable dans les paramètres de sécurité (minutes) ; l'expiration le suit
 * toujours d'au moins 10 minutes.
 */
final class PolitiqueSession
{
    public function __construct(private readonly Parametres $parametres) {}

    /** @return array<string, int> */
    private function profil(User $user): array
    {
        return config($user->estAdmin() ? 'besypo.session.admin' : 'besypo.session.pair');
    }

    public function delaiVerrouillage(User $user): int
    {
        $defaut = (int) $this->profil($user)['lock_after'];
        $minutes = $this->parametres->entier($user->estAdmin() ? 'securite.inactivite_admin_minutes' : 'securite.inactivite_pair_minutes');

        return $minutes === null || $minutes < 1 ? $defaut : $minutes * 60;
    }

    public function delaiExpiration(User $user): int
    {
        return max((int) $this->profil($user)['lifetime'], $this->delaiVerrouillage($user) + 600);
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
