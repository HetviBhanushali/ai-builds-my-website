<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('website_revisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('website_id')->constrained()->cascadeOnDelete();

            // Who made the change. Keep the history even if the user is deleted.
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();

            $table->string('section')->nullable();   // which section changed (hero, about...)
            $table->string('change_type');           // ai_generated, user_edit, ai_regenerated
            $table->json('content');                 // snapshot of the website content

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('website_revisions');
    }
};