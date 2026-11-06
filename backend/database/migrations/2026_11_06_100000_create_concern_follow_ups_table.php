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
        // A reporter saying a resolved concern persists. MENRO either reopens
        // the report or keeps it resolved with a reply to the reporter.
        Schema::create('concern_follow_ups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('environmental_concern_id')->constrained()->cascadeOnDelete();
            // One follow-up per resolution: a reopened and re-resolved report can get another.
            $table->foreignId('resolution_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('reporter_id')->constrained('users')->restrictOnDelete();
            $table->text('note');
            $table->timestamp('closed_at')->nullable();
            $table->foreignId('closed_by_id')->nullable()->constrained('users')->nullOnDelete();
            // reopened or kept_resolved
            $table->string('outcome', 16)->nullable();
            // Shown to the reporter.
            $table->text('reply')->nullable();
            $table->timestamps();

            $table->index(['environmental_concern_id', 'closed_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('concern_follow_ups');
    }
};
