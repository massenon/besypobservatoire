<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 5 : indicateur de danger imminent, mesures de protection et rubrique de signalement d'un cas
 * (PROPOSITION_MINEURS §3 et §5). Les deux derniers champs sont chiffrés par cast ; le signalement est une simple
 * trace (date, autorité, référence) : aucune obligation ni échéance n'est codée tant que le juriste n'a pas tranché.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cas', function (Blueprint $table) {
            $table->boolean('danger_imminent')->default(false)->after('priorite')->index();
            $table->text('mesures_protection')->nullable()->after('recit'); // chiffré
            $table->text('signalement')->nullable()->after('mesures_protection'); // chiffré (tableau)
        });
    }

    public function down(): void
    {
        Schema::table('cas', function (Blueprint $table) {
            $table->dropIndex(['danger_imminent']);
            $table->dropColumn(['danger_imminent', 'mesures_protection', 'signalement']);
        });
    }
};
