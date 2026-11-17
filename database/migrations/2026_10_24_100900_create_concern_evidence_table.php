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
        Schema::create('concern_evidence', function (Blueprint $table) {
            $table->id();
            $table->foreignId('environmental_concern_id')->constrained()->cascadeOnDelete();
            $table->foreignId('uploaded_by_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('concern_response_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('resolution_id')->nullable()->constrained()->cascadeOnDelete();
            // report | response | resolution
            $table->string('purpose', 12);
            $table->string('disk', 32);
            // Private storage path; never exposed through the API.
            $table->string('path')->unique();
            $table->string('original_name')->nullable();
            $table->string('mime_type', 64);
            $table->unsignedInteger('size_bytes');
            $table->unsignedSmallInteger('width')->nullable();
            $table->unsignedSmallInteger('height')->nullable();
            $table->timestamps();

            $table->index(['environmental_concern_id', 'purpose']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('concern_evidence');
    }
};
