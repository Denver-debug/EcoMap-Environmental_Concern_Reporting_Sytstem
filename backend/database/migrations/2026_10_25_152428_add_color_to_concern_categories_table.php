<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Display colours for the seeded categories (map markers and legends).
     * Each keeps a white marker glyph readable. Display configuration only.
     *
     * @var array<string, string>
     */
    private const DEFAULT_COLORS = [
        'illegal-dumping' => '#8a5a14',
        'improper-waste-disposal' => '#7c4dbd',
        'waste-burning' => '#c2410c',
        'water-pollution' => '#1570b3',
        'coastal-pollution' => '#0b7f78',
        'other' => '#4b5d55',
    ];

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('concern_categories', function (Blueprint $table) {
            $table->string('color', 7)->nullable()->after('icon');
        });

        foreach (self::DEFAULT_COLORS as $slug => $color) {
            DB::table('concern_categories')->where('slug', $slug)->whereNull('color')->update(['color' => $color]);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('concern_categories', function (Blueprint $table) {
            $table->dropColumn('color');
        });
    }
};
