<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 5 bis (D-44 à D-47) :
 * - 8 statuts de cas (4 nouveaux : en_attente, oriente, perdu_de_vue, abandonne). Les colonnes sont des varchar(20) : seules les
 *   contraintes CHECK MySQL changent. L'ancienne contrainte « clos_le implique clos » est retirée : `clos_le` devient la date d'entrée
 *   dans un statut FINAL, dont la liste est un paramètre du code (`StatutCas::finalite()`), donc aucune contrainte ne la fige ;
 * - dérogation au consentement : motifs paramétrables, justifications en ajout seul, indicateurs sur le cas et le suivi ;
 * - historique des attributions de cas (D-45).
 */
return new class extends Migration
{
    private const STATUTS = ['ouvert', 'en_attente', 'en_cours', 'transmis', 'oriente', 'perdu_de_vue', 'abandonne', 'clos'];

    public function up(): void
    {
        $mysql = in_array(DB::getDriverName(), ['mysql', 'mariadb'], true);
        $liste = "'".implode("','", self::STATUTS)."'";

        if ($mysql) {
            DB::statement('ALTER TABLE cas DROP CONSTRAINT cas_cloture_coherente');
            DB::statement("ALTER TABLE cas ADD CONSTRAINT cas_statut_valide CHECK (statut IN ({$liste}))");
            DB::statement("ALTER TABLE suivis_cas ADD CONSTRAINT suivis_cas_statut_valide CHECK (statut_apres IS NULL OR statut_apres IN ({$liste}))");
        }

        Schema::table('cas', function (Blueprint $table) {
            $table->boolean('sans_consentement')->default(false)->after('danger_imminent')->index();
        });
        Schema::table('suivis_cas', function (Blueprint $table) {
            $table->boolean('sans_consentement')->default(false)->after('masque');
        });

        Schema::create('motifs_sans_consentement', function (Blueprint $table) {
            $table->id();
            $table->string('libelle', 120)->unique();
            $table->string('slug', 140)->unique();
            $table->string('description', 500)->nullable();
            $table->string('couleur', 7)->nullable();
            $table->unsignedSmallInteger('ordre')->default(0);
            $table->boolean('actif')->default(true)->index();
            $table->timestamps();
        });

        // Justification d'un cas ou d'un suivi sans consentement actif : ajout seul, commentaire chiffré, visible des administrateurs.
        Schema::create('derogations_consentement', function (Blueprint $table) {
            $table->id();
            $table->char('ulid', 26)->unique();
            $table->foreignId('cas_id')->constrained('cas')->cascadeOnDelete();
            $table->foreignId('suivi_id')->nullable()->constrained('suivis_cas')->nullOnDelete();
            $table->foreignId('motif_id')->constrained('motifs_sans_consentement')->restrictOnDelete();
            $table->foreignId('auteur_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('commentaire'); // chiffré (cast)
            $table->timestamps();

            $table->index(['cas_id', 'created_at']);
        });

        // Historique des attributions : ajout seul. Le motif est chiffré ; aucune identité de personne accompagnée.
        Schema::create('attributions_cas', function (Blueprint $table) {
            $table->id();
            $table->char('ulid', 26)->unique();
            $table->foreignId('cas_id')->constrained('cas')->cascadeOnDelete();
            $table->foreignId('de_pair_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('vers_pair_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('attribue_par_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('motif'); // chiffré (cast)
            $table->timestamps();

            $table->index(['cas_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attributions_cas');
        Schema::dropIfExists('derogations_consentement');
        Schema::dropIfExists('motifs_sans_consentement');
        Schema::table('suivis_cas', function (Blueprint $table) {
            $table->dropColumn('sans_consentement');
        });
        Schema::table('cas', function (Blueprint $table) {
            $table->dropIndex(['sans_consentement']);
            $table->dropColumn('sans_consentement');
        });
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE suivis_cas DROP CONSTRAINT suivis_cas_statut_valide');
            DB::statement('ALTER TABLE cas DROP CONSTRAINT cas_statut_valide');
            DB::statement("ALTER TABLE cas ADD CONSTRAINT cas_cloture_coherente CHECK (clos_le IS NULL OR statut = 'clos')");
        }
    }
};
