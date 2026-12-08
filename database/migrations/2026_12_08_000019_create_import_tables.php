<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('import_runs', function (Blueprint $table) {
            $table->id();
            $table->char('ulid', 26)->unique();
            $table->string('statut', 20)->index(); // en_cours | termine | echoue | annule
            $table->json('options')->nullable();
            $table->char('source_empreinte', 64)->nullable(); // SHA-256 du dump, jamais son contenu
            $table->boolean('anonymise')->default(false);
            $table->string('environnement', 30);
            $table->timestamp('debut')->nullable();
            $table->timestamp('fin')->nullable();
            $table->json('rapport')->nullable();
            $table->string('lance_par', 100)->nullable();
            $table->timestamps();
        });

        Schema::create('import_mappings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('run_id')->constrained('import_runs')->restrictOnDelete();
            $table->string('table_legacy', 40);
            $table->unsignedBigInteger('id_legacy');
            $table->string('modele_type', 60);
            $table->unsignedBigInteger('modele_id')->nullable();
            $table->boolean('modele_cree')->default(true); // faux : ligne fusionnée dans un modèle existant
            $table->char('empreinte', 64);
            $table->timestamps();

            $table->unique(['table_legacy', 'id_legacy']);
            $table->index(['modele_type', 'modele_id']);
        });

        Schema::create('import_anomalies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('run_id')->constrained('import_runs')->cascadeOnDelete();
            $table->string('table_legacy', 40);
            $table->unsignedBigInteger('id_legacy')->nullable();
            $table->string('code', 40)->index();
            $table->string('gravite', 20); // info | avertissement | erreur
            $table->string('message', 500); // jamais de donnée personnelle
            $table->json('donnees')->nullable(); // noms de colonnes seulement
            $table->boolean('resolue')->default(false);
            $table->foreignId('resolue_par_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['run_id', 'gravite']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('import_anomalies');
        Schema::dropIfExists('import_mappings');
        Schema::dropIfExists('import_runs');
    }
};
