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
        // Non-monetary rewards a MENRO office offers residents for EcoPoints.
        Schema::create('rewards', function (Blueprint $table) {
            $table->id();
            $table->foreignId('municipality_id')->constrained()->restrictOnDelete();
            $table->string('title', 120);
            $table->text('description');
            // eco_goods | plants | certificate | experience | other
            $table->string('kind', 16);
            // EcoPoints spent to redeem.
            $table->unsignedInteger('cost');
            // Eco level the resident must have reached (1 = everyone).
            $table->unsignedTinyInteger('min_level')->default(1);
            // Units available in total; NULL = no limit. Cancelled redemptions free a unit.
            $table->unsignedInteger('stock')->nullable();
            // Redemptions per resident; NULL = no limit.
            $table->unsignedInteger('per_user_limit')->nullable()->default(1);
            // Where and when to collect, shown with the claim code.
            $table->text('claim_instructions');
            $table->boolean('is_active')->default(true);
            $table->timestamp('available_until')->nullable();
            $table->foreignId('created_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['municipality_id', 'is_active', 'cost']);
        });

        Schema::create('reward_redemptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reward_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('municipality_id')->constrained()->restrictOnDelete();
            // Cost when redeemed; later price changes never touch it.
            $table->unsignedInteger('points');
            // Shown to the resident as a QR code; MENRO scans it on hand-over.
            $table->string('claim_code', 16)->unique();
            // pending | claimed | cancelled
            $table->string('status', 16)->default('pending');
            $table->timestamp('claimed_at')->nullable();
            $table->foreignId('claimed_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('cancelled_at')->nullable();
            $table->foreignId('cancelled_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('cancellation_reason', 500)->nullable();
            $table->timestamps();

            $table->index(['reward_id', 'status']);
            $table->index(['user_id', 'status']);
            $table->index(['municipality_id', 'status', 'created_at']);
        });

        Schema::table('eco_point_transactions', function (Blueprint $table) {
            $table->foreignId('reward_redemption_id')->nullable()->after('gallery_post_id')->constrained()->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('eco_point_transactions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('reward_redemption_id');
        });

        Schema::dropIfExists('reward_redemptions');
        Schema::dropIfExists('rewards');
    }
};
