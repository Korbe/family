<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Wer in dieser Runde nicht mitmacht, etwa kleine Kinder.
        Schema::create('wichtel_exclusions', function (Blueprint $table) {
            $table->foreignId('wichtel_round_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->primary(['wichtel_round_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wichtel_exclusions');
    }
};
