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
        // Photos and videos of cleaned places, and photo contest entries.
        Schema::create('gallery_posts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('municipality_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('barangay_id')->nullable();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            // Set for contest entries.
            $table->foreignId('challenge_id')->nullable()->constrained()->nullOnDelete();
            // clean_up | contest_entry
            $table->string('kind', 16);
            // resident | barangay | menro
            $table->string('author_type', 12)->default('resident');
            // pending | approved | rejected | removed
            $table->string('status', 12)->default('pending');
            $table->string('title', 120);
            $table->text('caption')->nullable();
            $table->string('location_name', 160)->nullable();
            // Why MENRO did not approve or removed it; the author sees it.
            $table->string('review_note', 500)->nullable();
            $table->foreignId('reviewed_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->timestamp('featured_at')->nullable();
            // 1 for the winning entry of a photo contest, 2 for the runner-up, ...
            $table->unsignedTinyInteger('contest_rank')->nullable();
            $table->boolean('is_demo')->default(false);
            $table->timestamps();

            $table->index(['municipality_id', 'status', 'published_at']);
            $table->index(['status', 'created_at']);
            $table->index(['user_id', 'created_at']);
            $table->index(['challenge_id', 'status']);
            $table->index(['barangay_id', 'status']);

            // The barangay must belong to the post's municipality.
            $table->foreign(['barangay_id', 'municipality_id'])
                ->references(['id', 'municipality_id'])
                ->on('barangays')
                ->restrictOnDelete();
        });

        Schema::create('gallery_media', function (Blueprint $table) {
            $table->id();
            $table->foreignId('gallery_post_id')->constrained()->cascadeOnDelete();
            // image | video
            $table->string('type', 8);
            // before | after | photo
            $table->string('role', 8);
            $table->string('disk', 40);
            $table->string('path');
            // A still frame for videos, made by the uploader's browser.
            $table->string('poster_path')->nullable();
            $table->string('mime_type', 60);
            $table->unsignedInteger('size_bytes');
            $table->unsignedInteger('width')->nullable();
            $table->unsignedInteger('height')->nullable();
            $table->unsignedTinyInteger('position')->default(0);
            $table->timestamps();

            $table->index(['gallery_post_id', 'position']);
        });

        Schema::create('gallery_post_cheers', function (Blueprint $table) {
            $table->foreignId('gallery_post_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->primary(['gallery_post_id', 'user_id']);
            $table->index('user_id');
        });

        Schema::table('eco_point_transactions', function (Blueprint $table) {
            $table->foreignId('gallery_post_id')->nullable()->after('eco_event_id')->constrained()->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('eco_point_transactions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('gallery_post_id');
        });

        Schema::dropIfExists('gallery_post_cheers');
        Schema::dropIfExists('gallery_media');
        Schema::dropIfExists('gallery_posts');
    }
};
