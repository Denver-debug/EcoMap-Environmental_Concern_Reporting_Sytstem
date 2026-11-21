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
        // Barangay officials represent one barangay.
        Schema::table('role_assignments', function (Blueprint $table) {
            $table->foreignId('barangay_id')->nullable()->after('district_id')->constrained()->restrictOnDelete();
            // Virtual, because SQLite cannot add a stored generated column.
            $table->unsignedBigInteger('barangay_scope')->virtualAs('COALESCE(barangay_id, 0)');
        });

        // The new key also starts with user_id, so MySQL lets the old one go
        // (its user_id foreign key needs an index that starts with it).
        Schema::table('role_assignments', function (Blueprint $table) {
            $table->unique(['user_id', 'role_id', 'office_scope', 'district_scope', 'barangay_scope'], 'role_assignments_unique_scopes');
        });

        Schema::table('role_assignments', function (Blueprint $table) {
            $table->dropUnique('role_assignments_unique_scope');
            $table->index(['barangay_id', 'role_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('role_assignments', function (Blueprint $table) {
            $table->unique(['user_id', 'role_id', 'office_scope', 'district_scope'], 'role_assignments_unique_scope');
        });

        Schema::table('role_assignments', function (Blueprint $table) {
            $table->dropIndex(['barangay_id', 'role_id']);
            $table->dropUnique('role_assignments_unique_scopes');
        });

        Schema::table('role_assignments', function (Blueprint $table) {
            $table->dropColumn('barangay_scope');
            $table->dropConstrainedForeignId('barangay_id');
        });
    }
};
