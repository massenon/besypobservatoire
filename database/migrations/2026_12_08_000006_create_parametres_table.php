<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Aucun secret SMTP ici (.env). valeur null + type « entier » : retention illimitée par défaut.
        Schema::create('parametres', function (Blueprint $table) {
            $table->string('cle', 100)->primary();
            $table->string('groupe', 40)->index();
            $table->text('valeur')->nullable();
            $table->boolean('chiffre')->default(false);
            $table->string('type', 10)->default('texte');
            $table->foreignId('updated_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('updated_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('parametres');
    }
};
