<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 8 (D-62) : index des agrégats du tableau de bord, choisis sur mesure (60 000 cas, 30 000 personnes, 150 000 suivis) et non
 * par principe. Les index « couvrants » évitent la lecture des lignes (les cas portent un récit chiffré volumineux) :
 * - statut + suppression + clôture : décompte par statut et « clos ce mois-ci » ;
 * - statut + activité : cas sans suivi (la colonne `ouvert_le` couvre le repli de `coalesce`) ;
 * - ouvert_le : derniers cas déclarés (de 85-330 ms à moins d'une milliseconde) ;
 * - date des faits + suppression : cas par mois ;
 * - date du suivi : derniers suivis et suivis du mois d'un pair (de 550 à 60 ms).
 * Aucune donnée n'est touchée.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cas', function (Blueprint $table) {
            $table->index(['statut', 'deleted_at', 'clos_le'], 'cas_dsh_statut_idx');
            $table->index(['statut', 'derniere_activite_le', 'ouvert_le', 'deleted_at'], 'cas_dsh_activite_idx');
            $table->index('ouvert_le', 'cas_dsh_ouvert_idx');
            $table->index(['date_faits', 'deleted_at'], 'cas_dsh_faits_idx');
        });
        Schema::table('suivis_cas', function (Blueprint $table) {
            $table->index('date_suivi', 'suivis_cas_date_suivi_idx');
        });
    }

    public function down(): void
    {
        Schema::table('cas', function (Blueprint $table) {
            $table->dropIndex('cas_dsh_statut_idx');
            $table->dropIndex('cas_dsh_activite_idx');
            $table->dropIndex('cas_dsh_ouvert_idx');
            $table->dropIndex('cas_dsh_faits_idx');
        });
        Schema::table('suivis_cas', function (Blueprint $table) {
            $table->dropIndex('suivis_cas_date_suivi_idx');
        });
    }
};
