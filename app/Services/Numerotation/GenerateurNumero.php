<?php

declare(strict_types=1);

namespace App\Services\Numerotation;

use Illuminate\Support\Facades\DB;

/**
 * Numéros séquentiels par type et par année (CAS-AAAA-NNNNN, VIC-AAAA-NNNNN, DRT-AAAA-NNN), sans trou ni doublon.
 * Incrément sous verrou de ligne (`SELECT ... FOR UPDATE`) dans la transaction appelante (RG-020).
 */
final class GenerateurNumero
{
    public const CAS = 'CAS';

    public const VICTIME = 'VIC';

    public const DROIT = 'DRT';

    private const LARGEUR = [self::CAS => 5, self::VICTIME => 5, self::DROIT => 3];

    public function suivant(string $type, ?int $annee = null): string
    {
        $annee ??= (int) now()->format('Y');

        $dernier = DB::transaction(function () use ($type, $annee): int {
            DB::table('sequences_numeros')->insertOrIgnore(['type' => $type, 'annee' => $annee, 'dernier' => 0]);

            $ligne = DB::table('sequences_numeros')->where('type', $type)->where('annee', $annee)->lockForUpdate()->first();
            $prochain = (int) ($ligne->dernier ?? 0) + 1;
            DB::table('sequences_numeros')->where('type', $type)->where('annee', $annee)->update(['dernier' => $prochain]);

            return $prochain;
        });

        return self::formater($type, $annee, $dernier);
    }

    public static function formater(string $type, int $annee, int $rang): string
    {
        return sprintf('%s-%d-%0'.(self::LARGEUR[$type] ?? 5).'d', $type, $annee, $rang);
    }
}
