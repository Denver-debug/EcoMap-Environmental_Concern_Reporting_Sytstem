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
        // A resident's eco pet. One per account; its catalog lives in App\Support\PetCatalog.
        Schema::create('pets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('name', 24);
            // A key of PetCatalog::SPECIES: dog, cat, leafbun, sparkit, emberfox, tidalot, drakelet
            $table->string('species', 8);
            $table->string('coat', 16);
            // 1 = baby ... 5 = legend
            $table->unsignedTinyInteger('stage')->default(1);
            // Gained from food; with the owner's eco level it opens the next stage.
            $table->unsignedInteger('growth')->default(0);
            // 0-100 as of stats_at; both fall a little every hour.
            $table->unsignedTinyInteger('fullness');
            $table->unsignedTinyInteger('happiness');
            $table->timestamp('stats_at');
            // Equipped outfit keys, and the paid outfits bought so far.
            $table->string('hat', 24)->nullable();
            $table->string('neck', 24)->nullable();
            $table->json('owned_outfits')->nullable();
            // Play sessions used on played_on (application time zone).
            $table->unsignedTinyInteger('plays_today')->default(0);
            $table->date('played_on')->nullable();
            // The pet that follows the owner around the app.
            $table->boolean('show_companion')->default(true);
            $table->timestamp('last_fed_at')->nullable();
            $table->timestamp('evolved_at')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('pets');
    }
};
