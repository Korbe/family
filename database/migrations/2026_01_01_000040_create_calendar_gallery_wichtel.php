<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('calendar_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('family_id')->constrained()->cascadeOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('title', 120);
            $table->text('description')->nullable();
            $table->string('location', 160)->nullable();
            $table->boolean('all_day')->default(false);
            // UTC. Ganztägige Termine speichern Mitternacht UTC des gemeinten Kalendertags.
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->timestamps();

            $table->index(['family_id', 'starts_at']);
            $table->index(['family_id', 'ends_at']);
        });

        Schema::create('gallery_photos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('family_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('caption', 200)->nullable();
            $table->timestamps();

            $table->index(['family_id', 'id']);
        });

        // Nur technische Grundlage. Auslosung, Ausschlüsse und Teilnahmebedingungen
        // sind fachlich noch offen (siehe docs/OFFENE-ENTSCHEIDUNGEN.md).
        Schema::create('wichtel_rounds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('family_id')->constrained()->cascadeOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('name', 120);
            $table->string('status', 20)->default('draft');
            $table->timestamps();
        });

        Schema::create('wichtel_participants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('wichtel_round_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['wichtel_round_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wichtel_participants');
        Schema::dropIfExists('wichtel_rounds');
        Schema::dropIfExists('gallery_photos');
        Schema::dropIfExists('calendar_events');
    }
};
