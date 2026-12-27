<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('feed_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('family_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->text('body')->nullable();
            $table->timestamps();

            $table->index(['family_id', 'id']);
            $table->index(['family_id', 'created_at']);
        });

        Schema::create('feed_likes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('feed_message_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['feed_message_id', 'user_id']);
        });

        // Persönliche Hinweise des System-Bots. Bewusst getrennt von feed_messages,
        // damit sie nie über eine Feed-Abfrage bei anderen Mitgliedern landen.
        Schema::create('system_notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('family_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('type', 40);
            $table->string('dedupe_key', 80);
            $table->string('body', 500);
            $table->timestamps();

            $table->unique(['family_id', 'user_id', 'dedupe_key']);
            $table->index(['family_id', 'user_id', 'created_at']);
        });

        Schema::create('private_conversations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('family_id')->constrained()->cascadeOnDelete();
            // "<kleinere User-ID>:<größere User-ID>", verhindert doppelte Einzelchats.
            $table->string('direct_key', 50);
            $table->timestamp('last_message_at')->nullable();
            $table->timestamps();

            $table->unique(['family_id', 'direct_key']);
        });

        Schema::create('private_conversation_participants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('private_conversation_id')
                ->constrained(indexName: 'pc_participants_conversation_fk')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('last_read_message_id')->default(0);
            $table->timestamps();

            $table->unique(['private_conversation_id', 'user_id'], 'pc_participants_unique');
        });

        Schema::create('private_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('private_conversation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->text('body')->nullable();
            $table->timestamps();

            $table->index(['private_conversation_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('private_messages');
        Schema::dropIfExists('private_conversation_participants');
        Schema::dropIfExists('private_conversations');
        Schema::dropIfExists('system_notifications');
        Schema::dropIfExists('feed_likes');
        Schema::dropIfExists('feed_messages');
    }
};
