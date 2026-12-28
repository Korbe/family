<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['feed_messages', 'private_messages'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->boolean('view_once')->default(false)->after('body'));
        }

        // Wer hat was schon angesehen? Genau eine der beiden Nachrichten ist gesetzt.
        Schema::create('message_views', function (Blueprint $table) {
            $table->id();
            $table->foreignId('feed_message_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('private_message_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamp('opened_at');
            $table->timestamp('closed_at')->nullable();

            $table->unique(['feed_message_id', 'user_id']);
            $table->unique(['private_message_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('message_views');
        foreach (['feed_messages', 'private_messages'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->dropColumn('view_once'));
        }
    }
};
