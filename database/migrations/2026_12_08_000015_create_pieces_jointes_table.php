<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Fichiers sur le disque privé uniquement ; `nom_original` (chiffré) ne sert jamais de chemin.
        Schema::create('pieces_jointes', function (Blueprint $table) {
            $table->id();
            $table->char('ulid', 26)->unique();
            $table->string('attachable_type', 60); // morph map : victime, cas, user
            $table->unsignedBigInteger('attachable_id');
            $table->text('nom_original');
            $table->string('chemin', 255)->unique();
            $table->string('mime', 100);
            $table->unsignedInteger('taille'); // octets, 5 Mo max (validation)
            $table->char('sha256', 64)->index();
            $table->string('type', 20)->default('document');
            $table->foreignId('ajoute_par_id')->nullable()->constrained('users')->nullOnDelete();
            $table->softDeletes();
            $table->timestamps();

            $table->index(['attachable_type', 'attachable_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pieces_jointes');
    }
};
