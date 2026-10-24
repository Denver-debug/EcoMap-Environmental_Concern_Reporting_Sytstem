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
        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 40)->unique();
            $table->string('name', 80);
            // platform | district | office | self
            $table->string('scope', 20);
            $table->string('description')->nullable();
            $table->timestamps();
        });

        Schema::create('role_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('role_id')->constrained()->restrictOnDelete();
            $table->foreignId('menro_office_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('district_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('assigned_by_id')->nullable()->constrained('users')->nullOnDelete();
            // NULLs never collide in unique indexes, so the scopes are folded
            // into generated columns to make duplicate assignments impossible.
            $table->unsignedBigInteger('office_scope')->storedAs('COALESCE(menro_office_id, 0)');
            $table->unsignedBigInteger('district_scope')->storedAs('COALESCE(district_id, 0)');
            $table->timestamps();

            $table->unique(['user_id', 'role_id', 'office_scope', 'district_scope'], 'role_assignments_unique_scope');
            $table->index(['menro_office_id', 'role_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('role_assignments');
        Schema::dropIfExists('roles');
    }
};
