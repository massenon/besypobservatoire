<?php

declare(strict_types=1);

namespace App\Domain\Rules;

/**
 * Contrôle du texte d'un message interne (PROPOSITION_MINEURS §6 : aucune donnée identifiante dans la messagerie).
 * Refuse une adresse e-mail ou un numéro de téléphone (au moins 8 chiffres, séparateurs usuels tolérés) : les numéros de cas
 * (CAS-2026-00012) et les dates restent permis. Règle volontairement simple : elle réduit l'erreur, elle ne remplace pas la consigne.
 */
final class ContenuMessage
{
    public const MAX = 2000;

    public static function contientCoordonnees(string $texte): bool
    {
        if (preg_match('/[^\s@]+@[^\s@]+\.[^\s@]{2,}/u', $texte) === 1) {
            return true;
        }
        // On retire les numéros de cas et les dates avant de chercher une suite de chiffres.
        $sansCas = preg_replace(['/CAS-\d{4}-\d+/iu', '/\b\d{4}-\d{2}-\d{2}\b/', '/\b\d{1,2}[\/.]\d{1,2}[\/.]\d{2,4}\b/'], ' ', $texte) ?? $texte;
        foreach (preg_split('/[^\d\s().\-+]+/u', $sansCas) ?: [] as $segment) {
            $chiffres = preg_replace('/\D/', '', $segment) ?? '';
            if (strlen($chiffres) >= 8 && preg_match('/^[\d\s().\-+]+$/', trim($segment)) === 1) {
                return true;
            }
        }

        return false;
    }
}
