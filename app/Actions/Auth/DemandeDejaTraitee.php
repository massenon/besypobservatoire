<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use RuntimeException;

/** La demande a déjà reçu une décision (deux administrateurs simultanés, double clic). */
final class DemandeDejaTraitee extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('Cette demande a déjà été traitée.');
    }
}
