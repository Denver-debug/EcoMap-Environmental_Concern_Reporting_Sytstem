<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Reset links are replaced by emailed codes; links already sent stop working.
        DB::table('password_reset_tokens')->delete();

        Schema::table('password_reset_tokens', function (Blueprint $table) {
            // Guesses at the emailed code; it stops working after a few.
            $table->unsignedTinyInteger('attempts')->default(0)->after('token');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::table('password_reset_tokens')->delete();

        Schema::table('password_reset_tokens', function (Blueprint $table) {
            $table->dropColumn('attempts');
        });
    }
};
