<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Every existing report already has coordinates (they were always
     * required), so nothing is backfilled: the new columns stay null for
     * older reports rather than receiving invented values.
     */
    public function up(): void
    {
        Schema::table('environmental_concerns', function (Blueprint $table) {
            // Readable place name from reverse geocoding, when available.
            $table->string('location_address', 255)->nullable()->after('location_description');
            // Device-reported GPS accuracy radius; only kept for unmoved GPS fixes.
            $table->unsignedInteger('location_accuracy_m')->nullable()->after('location_source');

            // Map viewport (bounding box) queries within a municipality.
            $table->index(['municipality_id', 'latitude', 'longitude'], 'environmental_concerns_location_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('environmental_concerns', function (Blueprint $table) {
            $table->dropIndex('environmental_concerns_location_index');
            $table->dropColumn(['location_address', 'location_accuracy_m']);
        });
    }
};
