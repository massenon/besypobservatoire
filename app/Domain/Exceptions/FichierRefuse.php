<?php

declare(strict_types=1);

namespace App\Domain\Exceptions;

use DomainException;

/** Un fichier téléversé est refusé (type, taille, nom piégé ou contenu actif). Le message est destiné à l'utilisateur. */
final class FichierRefuse extends DomainException
{
    public static function type(): self
    {
        return new self('Ce type de fichier n\'est pas accepté. Formats autorisés : JPEG, PNG, WebP et PDF.');
    }

    public static function taille(int $maxMo): self
    {
        return new self("Ce fichier dépasse {$maxMo} Mo.");
    }

    public static function nomSuspect(): self
    {
        return new self('Le nom de ce fichier n\'est pas accepté. Renommez-le puis réessayez.');
    }

    public static function contenuActif(): self
    {
        return new self('Ce fichier contient des éléments actifs et ne peut pas être enregistré.');
    }

    public static function illisible(): self
    {
        return new self('Ce fichier est illisible ou corrompu.');
    }

    public static function photoInterdite(): self
    {
        return new self('Les photos sont désactivées ou interdites pour ce dossier.');
    }
}
