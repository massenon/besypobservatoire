<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Le jeton n'est jamais stocké : seul son SHA-256 l'est. Usage unique, 72 h.
        Schema::create('invitations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->char('jeton_hash', 64)->unique();
            $table->timestamp('expire_le');
            $table->timestamp('utilise_le')->nullable();
            $table->foreignId('cree_par_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->nullable();
        });

        // Mineurs (PROPOSITION_MINEURS §4) : accès aux dossiers de mineurs après formation validée.
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('formation_mineurs_validee_le')->nullable()->after('engagement_accepte_le');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('formation_mineurs_validee_le');
        });
        Schema::dropIfExists('invitations');
    }
};
