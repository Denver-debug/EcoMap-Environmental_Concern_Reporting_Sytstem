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
        // Clean-ups, tree planting, and other activities MENRO organizes.
        Schema::create('eco_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('municipality_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('barangay_id')->nullable();
            $table->string('title', 160);
            $table->text('description');
            $table->string('type', 24);
            // draft | published | cancelled
            $table->string('status', 16)->default('draft');
            $table->string('location_name', 200);
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->timestamp('starts_at');
            $table->timestamp('ends_at');
            $table->unsignedInteger('capacity')->nullable();
            // Credited to each attendee when MENRO checks them in.
            $table->unsignedInteger('points')->default(0);
            $table->text('what_to_bring')->nullable();
            $table->text('cancellation_reason')->nullable();
            $table->boolean('is_demo')->default(false);
            $table->foreignId('created_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('published_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            // When registrants were reminded; cleared when the start time changes.
            $table->timestamp('reminded_at')->nullable();
            $table->timestamps();

            $table->index(['municipality_id', 'status', 'starts_at']);
            $table->index(['status', 'starts_at']);

            // The barangay must belong to the event's municipality.
            $table->foreign(['barangay_id', 'municipality_id'])
                ->references(['id', 'municipality_id'])
                ->on('barangays')
                ->restrictOnDelete();
        });

        Schema::create('eco_event_registrations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('eco_event_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            // Barangay the attendee represents, captured at registration.
            $table->foreignId('barangay_id')->nullable()->constrained()->nullOnDelete();
            // Shown to the resident as a QR code; staff scan it to check them in.
            $table->string('ticket_code', 16)->unique();
            $table->timestamp('registered_at');
            $table->timestamp('checked_in_at')->nullable();
            $table->foreignId('checked_in_by_id')->nullable()->constrained('users')->nullOnDelete();
            // ticket (scanned or typed) | roster (picked from the list)
            $table->string('check_in_method', 8)->nullable();
            $table->timestamps();

            $table->unique(['eco_event_id', 'user_id']);
            $table->index(['eco_event_id', 'checked_in_at']);
            $table->index(['user_id', 'checked_in_at']);
        });

        Schema::table('eco_point_transactions', function (Blueprint $table) {
            $table->foreignId('eco_event_id')->nullable()->after('challenge_id')->constrained()->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('eco_point_transactions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('eco_event_id');
        });

        Schema::dropIfExists('eco_event_registrations');
        Schema::dropIfExists('eco_events');
    }
};
