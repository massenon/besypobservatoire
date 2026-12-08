<?php

declare(strict_types=1);

namespace App\Domain\Exceptions;

use DomainException;

/** Un élément de référentiel utilisé par des cas ne peut pas être supprimé : on le désactive (RG-010). */
final class ReferentielUtilise extends DomainException
{
    public function __construct()
    {
        parent::__construct('Cet élément est utilisé par des dossiers : il ne peut pas être supprimé, seulement désactivé.');
    }
}
