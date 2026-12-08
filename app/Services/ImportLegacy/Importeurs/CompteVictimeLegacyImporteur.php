<?php

declare(strict_types=1);

namespace App\Services\ImportLegacy\Importeurs;

use App\Services\ImportLegacy\ContexteImport;
use App\Services\ImportLegacy\Normaliseur;

/**
 * Table legacy `users` (comptes de chat des victimes) : aucun compte victime n'existe dans la nouvelle application (D-06).
 * Seul l'e-mail sert, via le profil, de valeur de repli ; identifiants, mots de passe, jetons et `sms_code` (en clair) ne sont jamais repris.
 */
final class CompteVictimeLegacyImporteur
{
    public function table(): string
    {
        return 'users';
    }

    public function executer(ContexteImport $ctx): void
    {
        if ($ctx->source->colonnes('users') === null) {
            return;
        }
        foreach ($ctx->source->lignes('users') as $ligne) {
            $ctx->lire('users');
            $ctx->compter('users', 'non_repris');
            foreach (['password', 'token', 'sms_code', 'username'] as $champ) {
                if (Normaliseur::texte($ligne[$champ] ?? null) !== null) {
                    $ctx->nonRepris('users.'.$champ);
                }
            }
        }
    }
}
