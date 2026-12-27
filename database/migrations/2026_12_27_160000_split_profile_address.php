<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Bisherige Adressen bleiben im Feld Straße erhalten, zerlegen lassen sie sich nicht sicher.
        Schema::table('profiles', fn (Blueprint $table) => $table->renameColumn('address', 'street'));
        Schema::table('profiles', function (Blueprint $table) {
            $table->string('house_number', 20)->nullable();
            $table->string('postal_code', 10)->nullable();
            $table->string('city', 120)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('profiles', fn (Blueprint $table) => $table->dropColumn(['house_number', 'postal_code', 'city']));
        Schema::table('profiles', fn (Blueprint $table) => $table->renameColumn('street', 'address'));
    }
};
