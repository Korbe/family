<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['feed_messages', 'private_messages'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->timestamp('edited_at')->nullable()->after('body'));
        }
    }

    public function down(): void
    {
        foreach (['feed_messages', 'private_messages'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->dropColumn('edited_at'));
        }
    }
};
