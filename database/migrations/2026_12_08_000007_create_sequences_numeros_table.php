<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Incrémenté par SELECT ... FOR UPDATE dans la transaction de création (phase 5).
        Schema::create('sequences_numeros', function (Blueprint $table) {
            $table->string('type', 10);
            $table->unsignedSmallInteger('annee');
            $table->unsignedInteger('dernier')->default(0);
            $table->primary(['type', 'annee']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sequences_numeros');
    }
};
