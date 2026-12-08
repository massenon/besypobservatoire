<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Trois référentiels administrables, de structure identique. Désactivation plutôt que suppression (RG-010). */
    private const TABLES = ['categories_cas' => true, 'types_violence' => true, 'types_service' => false];

    public function up(): void
    {
        foreach (self::TABLES as $nom => $avecLegacy) {
            Schema::create($nom, function (Blueprint $table) use ($avecLegacy) {
                $table->id();
                $table->string('libelle', 120)->unique();
                $table->string('slug', 140)->unique();
                $table->string('description', 500)->nullable();
                $table->string('couleur', 7)->nullable();
                $table->unsignedSmallInteger('ordre')->default(0);
                $table->boolean('actif')->default(true)->index();
                if ($avecLegacy) {
                    $table->unsignedBigInteger('legacy_id')->nullable()->unique();
                }
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        foreach (array_reverse(array_keys(self::TABLES)) as $nom) {
            Schema::dropIfExists($nom);
        }
    }
};
