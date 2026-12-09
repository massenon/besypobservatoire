<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 6 : messagerie interne et notifications.
 * - une seule conversation par cas (unicité de cas_id ; les archives et conversations internes n'ont pas de cas) ;
 * - masquage d'un message par un administrateur (motif chiffré, auteur, date) : le contenu n'est jamais détruit (RG-031) ;
 * - préférences de notification par utilisateur et par événement (docs/instructions/NOTIFICATIONS_SYSTEMS_INSTRUCTION §3) ;
 * - date du dernier rappel « cas sans suivi » (un rappel par cas et par intervalle, EX-NTF-04) ;
 * - index des non-lus de la barre latérale.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('conversations', function (Blueprint $table) {
            $table->unique('cas_id');
        });

        Schema::table('messages', function (Blueprint $table) {
            $table->foreignId('masque_par_id')->nullable()->after('masque')->constrained('users')->nullOnDelete();
            $table->timestamp('masque_le')->nullable()->after('masque_par_id');
            $table->text('masque_motif')->nullable()->after('masque_le'); // chiffré (cast)
        });

        Schema::create('preferences_notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('code', 60);
            $table->boolean('base')->default(true);
            $table->boolean('mail')->default(false);
            $table->timestamps();
            $table->unique(['user_id', 'code']);
        });

        Schema::table('cas', function (Blueprint $table) {
            $table->timestamp('dernier_rappel_le')->nullable()->after('derniere_activite_le');
        });

        Schema::table('conversation_participants', function (Blueprint $table) {
            $table->index(['user_id', 'conversation_id']);
        });
    }

    public function down(): void
    {
        Schema::table('conversation_participants', function (Blueprint $table) {
            $table->dropIndex(['user_id', 'conversation_id']);
        });
        Schema::table('cas', function (Blueprint $table) {
            $table->dropColumn('dernier_rappel_le');
        });
        Schema::dropIfExists('preferences_notifications');
        Schema::table('messages', function (Blueprint $table) {
            $table->dropConstrainedForeignId('masque_par_id');
            $table->dropColumn(['masque_le', 'masque_motif']);
        });
        Schema::table('conversations', function (Blueprint $table) {
            $table->dropUnique(['cas_id']);
        });
    }
};
