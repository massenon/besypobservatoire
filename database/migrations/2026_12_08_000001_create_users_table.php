<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->char('ulid', 26)->unique();
            $table->string('prenom', 100);
            $table->string('nom', 100);
            $table->string('email', 190)->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('telephone', 20)->nullable()->unique();
            $table->string('password')->nullable();
            $table->string('statut', 20)->default('en_attente')->index();
            $table->string('genre', 20)->default('non_precise');
            $table->string('ville', 100)->nullable();
            $table->string('pays', 100)->nullable()->default('Bénin');
            $table->text('adresse')->nullable(); // chiffrée par cast
            $table->string('photo_chemin')->nullable();
            // Fortify : 2FA TOTP
            $table->text('two_factor_secret')->nullable();
            $table->text('two_factor_recovery_codes')->nullable();
            $table->timestamp('two_factor_confirmed_at')->nullable();
            $table->string('engagement_version', 20)->nullable();
            $table->timestamp('engagement_accepte_le')->nullable();
            $table->timestamp('last_seen_at')->nullable()->index();
            $table->unsignedSmallInteger('connexions_echouees')->default(0);
            $table->timestamp('verrouille_jusqua')->nullable();
            $table->rememberToken();
            $table->unsignedBigInteger('legacy_id')->nullable()->unique();
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('password_reset_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sessions');
        Schema::dropIfExists('password_reset_tokens');
        Schema::dropIfExists('users');
    }
};
