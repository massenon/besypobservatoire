<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Demande d'inscription d'un pair : le compte `en_attente` existe, la décision d'un admin est tracée ici.
        Schema::create('demandes_acces', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->string('decision', 20)->default('en_attente')->index();
            $table->char('ip_hash', 64);
            $table->foreignId('decide_par_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decide_le')->nullable();
            $table->string('motif_refus', 255)->nullable();
            $table->timestamp('notifiee_le')->nullable(); // admins prévenus après vérification de l'e-mail
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('demandes_acces');
    }
};
