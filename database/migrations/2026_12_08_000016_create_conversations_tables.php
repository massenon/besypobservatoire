<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Chat INTERNE au personnel (D-06). `archive_victime` ne sert qu'à l'historique importé, lisible des admins seuls.
        Schema::create('conversations', function (Blueprint $table) {
            $table->id();
            $table->char('ulid', 26)->unique();
            $table->string('type', 20)->index(); // interne | cas | archive_victime
            $table->foreignId('cas_id')->nullable()->constrained('cas')->nullOnDelete();
            $table->foreignId('victime_id')->nullable()->constrained('victimes')->nullOnDelete();
            $table->string('sujet', 150)->nullable();
            $table->timestamp('dernier_message_le')->nullable()->index();
            $table->timestamps();
        });

        Schema::create('conversation_participants', function (Blueprint $table) {
            $table->foreignId('conversation_id')->constrained('conversations')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->timestamp('dernier_lu_le')->nullable();
            $table->primary(['conversation_id', 'user_id']);
        });

        Schema::create('messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversation_id')->constrained('conversations')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete(); // null : message de la victime (archives)
            $table->boolean('de_victime')->default(false);
            $table->text('contenu'); // chiffré
            $table->timestamp('lu_le')->nullable();
            $table->boolean('masque')->default(false);
            $table->unsignedBigInteger('legacy_id')->nullable()->unique();
            $table->timestamp('created_at')->nullable();

            $table->index(['conversation_id', 'created_at']);
            $table->index(['user_id', 'lu_le']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('messages');
        Schema::dropIfExists('conversation_participants');
        Schema::dropIfExists('conversations');
    }
};
