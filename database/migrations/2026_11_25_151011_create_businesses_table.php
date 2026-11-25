<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // up() runs when we execute "php artisan migrate"
    public function up(): void
    {
        Schema::create('businesses', function (Blueprint $table) {
            $table->id();

            // Which user owns this business. If the user is deleted, delete the business too.
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();

            $table->string('name');

            // A cleaned-up copy of the name (lowercase, no spaces or symbols).
            // We use it later to detect duplicate businesses.
            $table->string('name_normalized')->index();

            $table->string('city')->nullable(); // nullable = optional

            $table->timestamps(); // created_at and updated_at
        });
    }

    // down() runs when we undo the migration
    public function down(): void
    {
        Schema::dropIfExists('businesses');
    }
};