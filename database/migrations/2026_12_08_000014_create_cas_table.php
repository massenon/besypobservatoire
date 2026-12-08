<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cas', function (Blueprint $table) {
            $table->id();
            $table->char('ulid', 26)->unique();
            $table->string('numero', 20)->unique(); // CAS-AAAA-NNNNN (RG-020)
            $table->string('numero_legacy', 30)->nullable()->index(); // non unique en legacy
            $table->foreignId('victime_id')->constrained('victimes')->restrictOnDelete();
            $table->foreignId('pair_responsable_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('categorie_id')->constrained('categories_cas')->restrictOnDelete();
            $table->foreignId('type_violence_id')->constrained('types_violence')->restrictOnDelete();
            $table->string('statut', 20)->default('ouvert');
            $table->string('priorite', 20)->default('normale');
            $table->date('date_faits');
            $table->time('heure_faits')->nullable();
            $table->string('lieu', 150)->nullable();
            $table->longText('recit'); // chiffré (cast)
            $table->timestamp('ouvert_le');
            $table->timestamp('clos_le')->nullable()->index();
            $table->timestamp('derniere_activite_le')->nullable()->index();
            $table->string('motif_suppression', 255)->nullable();
            $table->unsignedBigInteger('legacy_id')->nullable()->unique();
            $table->softDeletes();
            $table->timestamps();

            $table->index(['pair_responsable_id', 'statut']);
            $table->index(['statut', 'date_faits']);
            $table->index(['categorie_id', 'date_faits']);
            $table->index(['type_violence_id', 'date_faits']);
            $table->index('date_faits');
        });

        // Un cas clos porte une date de clôture, et inversement. SQLite (tests) ne sait pas ajouter une contrainte après coup.
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement("ALTER TABLE cas ADD CONSTRAINT cas_cloture_coherente CHECK (clos_le IS NULL OR statut = 'clos')");
        }

        Schema::create('cas_types_service', function (Blueprint $table) {
            $table->foreignId('cas_id')->constrained('cas')->cascadeOnDelete();
            $table->foreignId('type_service_id')->constrained('types_service')->restrictOnDelete();
            $table->primary(['cas_id', 'type_service_id']);
        });

        // Suivis : append-only. L'auteur est null pour l'historique importé.
        Schema::create('suivis_cas', function (Blueprint $table) {
            $table->id();
            $table->char('ulid', 26)->unique();
            $table->foreignId('cas_id')->constrained('cas')->cascadeOnDelete();
            $table->foreignId('auteur_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('date_suivi');
            $table->string('qualification', 255)->nullable();
            $table->text('action')->nullable(); // chiffré
            $table->text('suivi')->nullable(); // chiffré
            $table->string('statut_apres', 20)->nullable();
            $table->unsignedBigInteger('rectifie_suivi_id')->nullable();
            $table->boolean('masque')->default(false);
            $table->string('motif_masquage', 255)->nullable();
            $table->unsignedBigInteger('legacy_id')->nullable()->unique();
            $table->timestamps();

            $table->foreign('rectifie_suivi_id')->references('id')->on('suivis_cas')->nullOnDelete();
            $table->index(['cas_id', 'date_suivi']);
        });

        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE suivis_cas ADD CONSTRAINT suivis_cas_contenu CHECK (action IS NOT NULL OR suivi IS NOT NULL)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('suivis_cas');
        Schema::dropIfExists('cas_types_service');
        Schema::dropIfExists('cas');
    }
};
