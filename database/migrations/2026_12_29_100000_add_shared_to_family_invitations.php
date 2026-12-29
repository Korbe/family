<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Gruppenlink: gilt bis zum Ablauf für beliebig viele Personen.
        Schema::table('family_invitations', fn (Blueprint $table) => $table->boolean('shared')->default(false)->after('email'));
    }

    public function down(): void
    {
        // Ohne die Spalte wären offene Gruppenlinks sonst normale Einladungen.
        DB::table('family_invitations')->where('shared', true)->delete();
        Schema::table('family_invitations', fn (Blueprint $table) => $table->dropColumn('shared'));
    }
};
