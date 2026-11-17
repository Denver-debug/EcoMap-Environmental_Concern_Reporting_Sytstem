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
        Schema::create('concern_status_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('environmental_concern_id')->constrained()->cascadeOnDelete();
            $table->string('from_status', 24)->nullable();
            $table->string('to_status', 24);
            $table->foreignId('changed_by_id')->nullable()->constrained('users')->nullOnDelete();
            // Shown to the reporter (for example a rejection reason).
            $table->text('note')->nullable();
            // Visible to MENRO personnel only.
            $table->text('internal_note')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['environmental_concern_id', 'created_at'], 'status_histories_concern_created_index');
        });

        Schema::create('concern_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('environmental_concern_id')->constrained()->cascadeOnDelete();
            $table->foreignId('assigned_to_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('assigned_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->date('target_date')->nullable();
            $table->text('note')->nullable();
            $table->timestamp('assigned_at');
            // Set when the report is reassigned; the open row is the current assignment.
            $table->timestamp('ended_at')->nullable();
            $table->timestamps();

            $table->index(['environmental_concern_id', 'ended_at']);
            $table->index(['assigned_to_id', 'ended_at']);
        });

        Schema::create('concern_responses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('environmental_concern_id')->constrained()->cascadeOnDelete();
            $table->foreignId('responder_id')->constrained('users')->restrictOnDelete();
            $table->text('notes');
            // public: visible to the reporter; internal: MENRO personnel only.
            $table->string('visibility', 10)->default('public');
            $table->timestamp('responded_at');
            $table->timestamps();

            $table->index(['environmental_concern_id', 'responded_at']);
        });

        Schema::create('resolutions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('environmental_concern_id')->constrained()->cascadeOnDelete();
            $table->foreignId('resolved_by_id')->constrained('users')->restrictOnDelete();
            $table->text('description');
            $table->timestamp('resolved_at');
            // Set when the report is reopened, so every resolution cycle is kept.
            $table->timestamp('superseded_at')->nullable();
            $table->timestamps();

            $table->index(['environmental_concern_id', 'superseded_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('resolutions');
        Schema::dropIfExists('concern_responses');
        Schema::dropIfExists('concern_assignments');
        Schema::dropIfExists('concern_status_histories');
    }
};
