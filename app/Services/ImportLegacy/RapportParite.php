<?php

declare(strict_types=1);

namespace App\Services\ImportLegacy;

use Illuminate\Support\Facades\DB;

/**
 * Rapport de parité d'une exécution (BASE_DE_DONNEES §10.6). Ne contient AUCUNE donnée personnelle :
 * uniquement des compteurs, des sommes de contrôle, des codes d'anomalie et la correspondance des numéros de cas.
 */
final class RapportParite
{
    private const TABLES = ['violence_type', 'category', 'admin', 'users', 'profile', 'cas', 'suivicas', 'logs', 'chat_message', 'system_setting'];

    /** @return array<string, mixed> */
    public function construire(ContexteImport $ctx): array
    {
        $tables = [];
        $ecarts = [];
        foreach (self::TABLES as $table) {
            $stats = ['lus' => 0] + array_fill_keys(ContexteImport::ISSUES, 0);
            foreach ($ctx->stats[$table] ?? [] as $cle => $valeur) {
                $stats[$cle] = $valeur;
            }
            $somme = array_sum(array_intersect_key($stats, array_flip(ContexteImport::ISSUES)));
            $stats['parite_ok'] = $somme === $stats['lus'];
            if (! $stats['parite_ok']) {
                $ecarts[] = $table;
            }
            $stats['somme_ids_lus'] = $ctx->sommesIds[$table] ?? 0;
            $stats['somme_ids_importes'] = (int) DB::table('import_mappings')->where('table_legacy', $table)->whereNotNull('modele_id')->sum('id_legacy');
            $tables[$table] = $stats;
        }

        $parGravite = ['info' => 0, 'avertissement' => 0, 'erreur' => 0];
        foreach ($ctx->anomalies as $gravites) {
            foreach ($gravites as $gravite => $nombre) {
                $parGravite[$gravite] += $nombre;
            }
        }
        ksort($ctx->anomalies);

        return [
            'simulation' => $ctx->simulation,
            'anonymise' => $ctx->anonymise,
            'tables' => $tables,
            'parite' => ['comptes_egaux' => $ecarts === [], 'tables_en_ecart' => $ecarts],
            'references' => [
                'cas_sans_victime' => DB::table('cas')->leftJoin('victimes', 'victimes.id', '=', 'cas.victime_id')->whereNull('victimes.id')->count(),
                'suivis_sans_cas' => DB::table('suivis_cas')->leftJoin('cas', 'cas.id', '=', 'suivis_cas.cas_id')->whereNull('cas.id')->count(),
                'messages_sans_conversation' => DB::table('messages')->leftJoin('conversations', 'conversations.id', '=', 'messages.conversation_id')->whereNull('conversations.id')->count(),
            ],
            'anomalies' => ['par_code' => $ctx->anomalies, 'par_gravite' => $parGravite],
            'champs_non_repris' => $ctx->champsNonRepris,
            'correspondance_numeros_cas' => $ctx->correspondanceNumeros,
        ];
    }
}
