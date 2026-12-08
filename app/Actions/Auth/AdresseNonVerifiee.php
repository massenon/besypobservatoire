<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use RuntimeException;

/** Approbation refusée : l'adresse e-mail du demandeur n'est pas encore vérifiée. */
final class AdresseNonVerifiee extends RuntimeException
{
    public function __construct()
    {
        parent::__construct("L'adresse e-mail du demandeur n'est pas encore vérifiée.");
    }
}
