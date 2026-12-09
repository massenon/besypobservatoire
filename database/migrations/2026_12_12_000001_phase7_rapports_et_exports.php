<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 7 : la table `exports` existe depuis la migration 17 ; on y ajoute les index dont ont besoin la purge horaire des fichiers
 * expirés (`expire_le`) et la vérification d'accès du téléchargement (`user_id`, `created_at`). Aucune donnée n'est touchée.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('exports', function (Blueprint $table) {
            $table->index('expire_le', 'exports_expire_le_idx');
            $table->index(['user_id', 'created_at'], 'exports_user_created_idx');
        });
    }

    public function down(): void
    {
        Schema::table('exports', function (Blueprint $table) {
            $table->dropIndex('exports_expire_le_idx');
            $table->dropIndex('exports_user_created_idx');
        });
    }
};
