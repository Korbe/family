<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('gallery_albums', function (Blueprint $table) {
            $table->id();
            $table->foreignId('family_id')->constrained()->cascadeOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('name', 80);
            $table->timestamps();
        });

        Schema::table('gallery_photos', function (Blueprint $table) {
            $table->foreignId('album_id')->nullable()->constrained('gallery_albums')->nullOnDelete();
            // Höchster Wert steht vorne, neue Fotos brauchen so kein Umnummerieren.
            $table->unsignedBigInteger('position')->default(0);
            $table->index(['family_id', 'album_id', 'position']);
        });

        // Bisherige Reihenfolge: neueste zuerst.
        DB::table('gallery_photos')->update(['position' => DB::raw('id')]);
    }

    public function down(): void
    {
        Schema::table('gallery_photos', function (Blueprint $table) {
            $table->dropForeign(['album_id']);
            $table->dropIndex(['family_id', 'album_id', 'position']);
            $table->dropColumn(['album_id', 'position']);
        });
        Schema::dropIfExists('gallery_albums');
    }
};
