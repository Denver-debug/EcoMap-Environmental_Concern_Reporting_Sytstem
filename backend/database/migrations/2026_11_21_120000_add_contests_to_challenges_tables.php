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
        Schema::table('challenges', function (Blueprint $table) {
            // Photo contests: who enters, and how many entries each may submit.
            $table->string('entrant_type', 12)->default('individual')->after('scope');
            $table->unsignedTinyInteger('entry_limit')->nullable()->after('per_user_daily_cap');
        });

        // Winning contest entries and the leading barangays of barangay
        // challenges, shown in the gallery and on barangay pages.
        Schema::create('challenge_winners', function (Blueprint $table) {
            $table->id();
            $table->foreignId('challenge_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('rank');
            $table->foreignId('gallery_post_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            // Set when a barangay won: a barangay contest or barangay standings.
            $table->foreignId('barangay_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('awarded_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('awarded_at');
            $table->timestamps();

            $table->unique(['challenge_id', 'gallery_post_id']);
            $table->unique(['challenge_id', 'barangay_id']);
            $table->index(['barangay_id', 'rank']);
            $table->index(['user_id', 'rank']);
        });

        // Progress can now come from approved clean-up posts and event
        // check-ins as well as reports; each source counts once.
        Schema::table('challenge_progress_events', function (Blueprint $table) {
            $table->unsignedBigInteger('environmental_concern_id')->nullable()->change();
            $table->foreignId('gallery_post_id')->nullable()->after('environmental_concern_id')->constrained()->nullOnDelete();
            $table->foreignId('eco_event_id')->nullable()->after('gallery_post_id')->constrained()->nullOnDelete();

            $table->unique(['challenge_id', 'gallery_post_id'], 'progress_events_challenge_post_unique');
            $table->unique(['challenge_id', 'eco_event_id', 'user_id'], 'progress_events_challenge_event_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('challenge_progress_events', function (Blueprint $table) {
            $table->dropUnique('progress_events_challenge_event_unique');
            $table->dropUnique('progress_events_challenge_post_unique');
            $table->dropConstrainedForeignId('eco_event_id');
            $table->dropConstrainedForeignId('gallery_post_id');
        });

        Schema::dropIfExists('challenge_winners');

        Schema::table('challenges', function (Blueprint $table) {
            $table->dropColumn(['entrant_type', 'entry_limit']);
        });
    }
};
