<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Textes versionnés : un texte publié n'est jamais modifié (nouvelle version à la place).
        Schema::create('textes_consentement', function (Blueprint $table) {
            $table->id();
            $table->string('version', 20)->unique();
            $table->string('type', 20)->default('standard'); // standard | mineur | legacy
            $table->mediumText('contenu');
            $table->timestamp('publie_le')->nullable();
            $table->boolean('actif')->default(false)->index();
            $table->foreignId('created_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('textes_consentement');
    }
};
