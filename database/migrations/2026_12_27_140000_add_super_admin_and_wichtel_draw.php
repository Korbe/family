<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // Darf Familien gründen. Gibt bewusst keinen Einblick in fremde Familien.
            $table->boolean('is_super_admin')->default(false);
        });

        Schema::table('wichtel_rounds', function (Blueprint $table) {
            $table->dropColumn('status');
            $table->timestamp('drawn_at')->nullable();
            // Eine Runde je Familie. Für die nächste wird die alte beendet.
            $table->unique('family_id');
        });

        Schema::table('wichtel_participants', function (Blueprint $table) {
            $table->string('wish', 500)->default('');
            // Wen diese Person beschenkt. Erst nach der Auslosung gesetzt.
            $table->foreignId('recipient_id')->nullable()->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('wichtel_participants', function (Blueprint $table) {
            $table->dropConstrainedForeignId('recipient_id');
            $table->dropColumn('wish');
        });

        Schema::table('wichtel_rounds', function (Blueprint $table) {
            // MySQL braucht für den Fremdschlüssel weiterhin einen Index.
            $table->index('family_id');
            $table->dropUnique(['family_id']);
            $table->dropColumn('drawn_at');
            $table->string('status', 20)->default('draft');
        });

        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('is_super_admin'));
    }
};
