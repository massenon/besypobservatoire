<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('victimes', function (Blueprint $table) {
            $table->id();
            $table->char('ulid', 26)->unique();
            $table->string('code', 20)->unique(); // VIC-AAAA-NNNNN
            $table->foreignId('pair_referent_id')->constrained('users')->restrictOnDelete();

            // Champs chiffrés (cast `encrypted`) : colonnes text, ni triables ni filtrables.
            $table->text('prenom');
            $table->text('nom');
            $table->char('nom_hash', 64)->nullable()->index(); // HMAC(prenom|nom normalisé)
            $table->string('genre', 20)->default('non_precise');
            $table->text('date_naissance')->nullable();
            $table->unsignedSmallInteger('annee_naissance')->nullable()->index(); // statistiques
            $table->string('tranche_age', 20)->default('non_precise'); // moins_15 | 15_17 | 18_plus | non_precise
            $table->string('situation_matrimoniale', 20)->default('non_precise');
            $table->string('profession', 120)->nullable();
            $table->text('telephone')->nullable();
            $table->char('telephone_hash', 64)->nullable()->index();
            $table->text('email')->nullable();
            $table->char('email_hash', 64)->nullable()->index();
            $table->string('pays', 100)->nullable();
            $table->string('ville', 100)->nullable()->index();
            $table->string('region', 100)->nullable()->index();
            $table->text('adresse')->nullable();
            $table->string('photo_chemin')->nullable(); // disque privé, facultatif
            // Données sensibles (D-07) : facultatives, chiffrées, jamais collectées pour un mineur.
            $table->text('orientation_sexuelle')->nullable();
            $table->text('identite_genre')->nullable();
            // Mineurs (PROPOSITION_MINEURS §5) : représentant légal, contexte de protection (JSON chiffré).
            $table->text('representant_legal')->nullable();
            $table->text('contexte_protection')->nullable();

            $table->boolean('consentement_actif')->default(false)->index(); // dérivé du dernier consentement
            $table->boolean('a_verifier')->default(false); // marqueur d'import
            $table->timestamp('anonymise_le')->nullable();
            $table->date('retention_jusqua')->nullable()->index(); // null = illimitée (D-10)
            $table->string('motif_suppression', 255)->nullable();
            $table->unsignedBigInteger('legacy_id')->nullable()->unique();
            $table->softDeletes();
            $table->timestamps();

            $table->index(['pair_referent_id', 'created_at']);
            $table->index('deleted_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('victimes');
    }
};
