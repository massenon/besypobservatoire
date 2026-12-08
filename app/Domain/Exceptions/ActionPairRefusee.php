<?php

declare(strict_types=1);

namespace App\Domain\Exceptions;

use DomainException;

/** Une action de gestion d'un pair est refusée par une règle métier (le message est destiné à l'administrateur). */
final class ActionPairRefusee extends DomainException
{
    public static function transition(): self
    {
        return new self('Ce changement de statut n\'est pas autorisé pour ce compte.');
    }

    public static function archivageBloque(int $cas, int $victimes): self
    {
        $parties = [];
        if ($cas > 0) {
            $parties[] = 'responsable de '.$cas.' cas non clos';
        }
        if ($victimes > 0) {
            $parties[] = 'référent de '.$victimes.' '.($victimes > 1 ? 'personnes accompagnées' : 'personne accompagnée');
        }

        return new self('Ce pair est '.implode(' et ', $parties).' : réaffectez-les d\'abord.');
    }

    public static function cibleInvalide(): self
    {
        return new self('Le pair qui reçoit les dossiers doit être un pair actif, différent du pair d\'origine.');
    }

    public static function cibleNonHabilitee(): self
    {
        return new self('Des dossiers de mineurs sont concernés : le pair qui les reçoit doit avoir validé la formation « mineurs ».');
    }

    public static function invitationImpossible(): self
    {
        return new self('Aucune invitation en attente pour ce compte.');
    }
}
