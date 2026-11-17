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
        Schema::create('municipalities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('province_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('district_id')->nullable();
            $table->string('name', 120);
            $table->string('slug', 140)->unique();
            $table->string('psgc_code', 20)->nullable()->unique();
            $table->string('timezone', 64)->default('Asia/Manila');
            $table->decimal('center_lat', 10, 7)->nullable();
            $table->decimal('center_lng', 10, 7)->nullable();
            $table->unsignedTinyInteger('default_zoom')->default(13);
            $table->longText('boundary_geojson')->nullable();
            $table->string('boundary_source')->nullable();
            $table->boolean('boundary_verified')->default(false);
            $table->boolean('is_active')->default(false);
            $table->boolean('is_demo')->default(false);
            $table->timestamp('onboarded_at')->nullable();
            $table->timestamps();

            $table->unique(['province_id', 'name']);
            $table->index('is_active');

            // A municipality's district must belong to the same province.
            $table->foreign(['district_id', 'province_id'])
                ->references(['id', 'province_id'])
                ->on('districts')
                ->restrictOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('municipalities');
    }
};
