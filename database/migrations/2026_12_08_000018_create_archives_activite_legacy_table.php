<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Ancien `logs.activity` : texte libre contenant parfois des noms, donc chiffré, jamais rendu en HTML.
        Schema::create('archives_activite_legacy', function (Blueprint $table) {
            $table->id();
            $table->foreignId('auteur_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('texte');
            $table->timestamp('date_activite')->nullable()->index();
            $table->unsignedBigInteger('legacy_id')->nullable()->unique();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('archives_activite_legacy');
    }
};
