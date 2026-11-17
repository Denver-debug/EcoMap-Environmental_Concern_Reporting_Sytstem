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
        Schema::create('point_rules', function (Blueprint $table) {
            $table->id();
            // NULL = platform default; a municipality rule overrides it.
            $table->foreignId('municipality_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('event', 32);
            $table->integer('points');
            $table->boolean('is_active')->default(true);
            $table->unsignedBigInteger('municipality_scope')->storedAs('COALESCE(municipality_id, 0)');
            $table->timestamps();

            $table->unique(['municipality_scope', 'event']);
        });

        Schema::create('eco_point_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('municipality_id')->nullable()->constrained()->nullOnDelete();
            $table->integer('points');
            // report_verified | challenge_reward | adjustment
            $table->string('type', 24);
            $table->foreignId('environmental_concern_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('challenge_id')->nullable()->constrained()->nullOnDelete();
            $table->string('reason');
            // Derived from the source event; guarantees each event pays out once.
            $table->string('idempotency_key', 120)->unique();
            $table->foreignId('created_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['user_id', 'created_at']);
            $table->index(['municipality_id', 'created_at']);
        });

        Schema::create('user_badges', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('badge_id')->constrained()->cascadeOnDelete();
            $table->foreignId('challenge_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('earned_at');

            $table->unique(['user_id', 'badge_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('user_badges');
        Schema::dropIfExists('eco_point_transactions');
        Schema::dropIfExists('point_rules');
    }
};
