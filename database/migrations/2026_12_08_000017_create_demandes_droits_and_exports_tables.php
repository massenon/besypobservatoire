<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('demandes_droits', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 20)->unique(); // DRT-AAAA-NNN
            $table->foreignId('victime_id')->nullable()->constrained('victimes')->nullOnDelete();
            $table->string('type', 20);
            $table->string('statut', 20)->default('recue')->index();
            $table->timestamp('recue_le');
            $table->date('echeance_le')->index(); // J+30
            $table->foreignId('traite_par_id')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('identite_verifiee')->default(false);
            $table->text('notes')->nullable(); // chiffré
            $table->timestamp('traitee_le')->nullable();
            $table->string('preuve_chemin', 255)->nullable();
            $table->timestamps();
        });

        Schema::create('exports', function (Blueprint $table) {
            $table->id();
            $table->char('ulid', 26)->unique();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->string('rapport', 60);
            $table->string('format', 10);
            $table->json('filtres')->nullable();
            $table->unsignedInteger('lignes')->default(0);
            $table->string('chemin', 255)->nullable();
            $table->timestamp('expire_le')->nullable();
            $table->timestamp('telecharge_le')->nullable();
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('exports');
        Schema::dropIfExists('demandes_droits');
    }
};
