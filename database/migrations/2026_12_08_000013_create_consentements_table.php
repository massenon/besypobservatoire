<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Append-only : un retrait de consentement est une nouvelle ligne `accorde = 0`.
        Schema::create('consentements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('victime_id')->constrained('victimes')->cascadeOnDelete();
            $table->foreignId('texte_id')->constrained('textes_consentement')->restrictOnDelete();
            $table->boolean('accorde');
            $table->boolean('partage_autorise')->default(false);
            $table->boolean('donnees_sensibles_autorise')->default(false); // orientation / identité de genre (D-07)
            $table->string('moyen_recueil', 10);
            $table->string('source', 20)->default('application'); // application | import_legacy
            $table->foreignId('recueilli_par_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('recueilli_le');
            $table->timestamp('created_at')->nullable();

            $table->index(['victime_id', 'recueilli_le']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('consentements');
    }
};
