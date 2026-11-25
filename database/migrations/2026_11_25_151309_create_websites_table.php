<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('websites', function (Blueprint $table) {
            $table->id();

            // unique() means each business has at most one website.
            $table->foreignId('business_id')->unique()->constrained()->cascadeOnDelete();

            // The public address, e.g. /sites/sharma-bakery. Must be unique.
            $table->string('slug')->unique();

            $table->string('template')->default('classic');
            $table->string('status')->default('draft'); // draft or published

            // All sections (header, hero, about...) stored as one JSON document.
            $table->json('content')->nullable();

            $table->timestamp('published_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('websites');
    }
};