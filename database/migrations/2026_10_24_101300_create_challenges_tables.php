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
        Schema::create('challenges', function (Blueprint $table) {
            $table->id();
            $table->string('title', 160);
            $table->text('description');
            $table->text('instructions')->nullable();
            $table->string('type', 32);
            // platform | municipality | barangay
            $table->string('scope', 16);
            $table->foreignId('municipality_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('status', 16)->default('draft');
            $table->timestamp('starts_at');
            $table->timestamp('ends_at');
            $table->boolean('requires_enrollment')->default(false);
            $table->string('metric', 40);
            $table->unsignedInteger('target_value')->default(1);
            $table->string('scoring_method', 24)->default('goal_completion');
            $table->unsignedInteger('reward_points')->default(0);
            $table->foreignId('reward_badge_id')->nullable()->constrained('badges')->nullOnDelete();
            $table->unsignedInteger('max_rewarded_participants')->nullable();
            $table->unsignedSmallInteger('per_user_daily_cap')->nullable();
            $table->unsignedInteger('rules_version')->default(1);
            $table->boolean('is_demo')->default(false);
            $table->foreignId('created_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('published_at')->nullable();
            $table->timestamp('paused_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'starts_at']);
            $table->index(['status', 'ends_at']);
            $table->index(['municipality_id', 'status']);
        });

        Schema::create('challenge_barangays', function (Blueprint $table) {
            $table->foreignId('challenge_id')->constrained()->cascadeOnDelete();
            $table->foreignId('barangay_id')->constrained()->restrictOnDelete();

            $table->primary(['challenge_id', 'barangay_id']);
        });

        Schema::create('challenge_categories', function (Blueprint $table) {
            $table->foreignId('challenge_id')->constrained()->cascadeOnDelete();
            $table->foreignId('concern_category_id')->constrained()->restrictOnDelete();

            $table->primary(['challenge_id', 'concern_category_id']);
        });

        Schema::create('challenge_participations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('challenge_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            // Barangay the participant represents, captured at enrollment.
            $table->foreignId('barangay_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('enrolled_at');
            $table->unsignedInteger('progress')->default(0);
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('rewarded_at')->nullable();
            $table->unsignedInteger('final_rank')->nullable();
            $table->timestamps();

            $table->unique(['challenge_id', 'user_id']);
            $table->index(['challenge_id', 'progress']);
        });

        Schema::create('challenge_progress_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('challenge_id')->constrained()->cascadeOnDelete();
            $table->foreignId('challenge_participation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('environmental_concern_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('barangay_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedInteger('value')->default(1);
            $table->timestamp('occurred_at');
            $table->timestamp('created_at')->useCurrent();

            // A report can contribute to a challenge at most once.
            $table->unique(['challenge_id', 'environmental_concern_id'], 'progress_events_challenge_concern_unique');
            $table->index(['challenge_id', 'barangay_id']);
        });

        Schema::create('challenge_revisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('challenge_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('rules_version');
            // created | updated | status_changed | completed
            $table->string('change_type', 24);
            $table->foreignId('changed_by_id')->nullable()->constrained('users')->nullOnDelete();
            // Immutable historical record of what changed and the full rule
            // configuration at that moment.
            $table->json('changes')->nullable();
            $table->json('snapshot');
            $table->timestamp('created_at')->useCurrent();

            $table->index(['challenge_id', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('challenge_revisions');
        Schema::dropIfExists('challenge_progress_events');
        Schema::dropIfExists('challenge_participations');
        Schema::dropIfExists('challenge_categories');
        Schema::dropIfExists('challenge_barangays');
        Schema::dropIfExists('challenges');
    }
};
