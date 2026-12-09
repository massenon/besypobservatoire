<?php

declare(strict_types=1);

namespace App\Domain\Exceptions;

use DomainException;

/** Un export est refusé par une règle (message destiné à l'utilisateur connecté, sans détail technique). */
final class ExportRefuse extends DomainException
{
    public static function motDePasse(): self
    {
        return new self('Mot de passe incorrect : l\'export n\'a pas été créé.');
    }

    public static function trop(): self
    {
        return new self('Trop d\'exports en peu de temps. Patientez une minute avant de recommencer.');
    }

    public static function verrou(): self
    {
        return new self('Trop de mots de passe incorrects. Patientez avant de recommencer.');
    }

    public static function pdfTropLong(): self
    {
        return new self('Cette liste est trop longue pour un PDF : choisissez Excel (XLSX) ou CSV.');
    }

    public static function format(): self
    {
        return new self('Ce format n\'est pas disponible pour cet export.');
    }

    public static function echec(): self
    {
        return new self('L\'export a échoué, réessayez ou contactez l\'administrateur.');
    }
}
