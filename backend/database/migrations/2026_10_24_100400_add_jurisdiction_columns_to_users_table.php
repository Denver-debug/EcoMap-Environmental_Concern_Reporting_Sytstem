<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('status', 20)->default('active')->after('password')->index();
            $table->string('phone', 40)->nullable()->after('email');
            $table->foreignId('municipality_id')->nullable()->after('phone')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('barangay_id')->nullable()->after('municipality_id');
            $table->boolean('is_demo')->default(false)->after('status');
            $table->timestamp('last_login_at')->nullable()->after('is_demo');

            $table->foreign(['barangay_id', 'municipality_id'])
                ->references(['id', 'municipality_id'])
                ->on('barangays')
                ->restrictOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropForeign(['barangay_id', 'municipality_id']);
            $table->dropConstrainedForeignId('municipality_id');
            $table->dropColumn(['status', 'phone', 'barangay_id', 'is_demo', 'last_login_at']);
        });
    }
};
