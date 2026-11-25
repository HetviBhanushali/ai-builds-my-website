<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sources', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();

            // pdf, image, price_list, website, social, google_business, web_search
            $table->string('type');

            $table->string('url', 2048)->nullable();      // for links
            $table->string('file_path')->nullable();      // for uploaded files
            $table->string('original_name')->nullable();  // the user's file name
            $table->string('mime_type')->nullable();

            // pending, done, failed, blocked (blocked = site refused or was unsafe to fetch)
            $table->string('status')->default('pending');

            $table->longText('extracted_text')->nullable(); // text we read from the source
            $table->text('error_message')->nullable();      // why it failed, if it did

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sources');
    }
};