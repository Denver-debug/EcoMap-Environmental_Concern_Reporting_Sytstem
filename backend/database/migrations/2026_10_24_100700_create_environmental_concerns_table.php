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
        Schema::create('environmental_concerns', function (Blueprint $table) {
            $table->id();
            // Assigned right after insert (ECO-{year}-{id}) inside the same transaction.
            $table->string('reference', 24)->nullable()->unique();
            $table->foreignId('municipality_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('barangay_id')->nullable();
            $table->foreignId('reporter_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('concern_category_id')->constrained()->restrictOnDelete();
            $table->text('description');
            $table->string('location_description', 160)->nullable();
            $table->decimal('latitude', 10, 7);
            $table->decimal('longitude', 10, 7);
            $table->string('location_source', 10)->default('manual');
            // Current workflow state. Kept in sync with concern_status_histories
            // inside the same transaction; see docs/DATABASE.md.
            $table->string('status', 24)->default('submitted');
            $table->string('priority', 10)->default('normal');
            $table->foreignId('assigned_to_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('duplicate_of_id')->nullable()->constrained('environmental_concerns')->nullOnDelete();
            $table->timestamp('submitted_at');
            $table->timestamp('verified_at')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->boolean('is_demo')->default(false);
            $table->timestamps();

            $table->index(['municipality_id', 'status']);
            $table->index(['municipality_id', 'submitted_at']);
            $table->index(['reporter_id', 'submitted_at']);
            $table->index(['assigned_to_id', 'status']);

            // The barangay must belong to the report's municipality.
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
        Schema::dropIfExists('environmental_concerns');
    }
};
