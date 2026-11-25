<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('business_facts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();

            // Where the fact came from. NULL means the user typed it themselves.
            // If the source is deleted, keep the fact but clear this link.
            $table->foreignId('source_id')->nullable()->constrained()->nullOnDelete();

            // What kind of fact: phone, email, address, opening_hours, service...
            $table->string('field_name');
            $table->text('value');

            // unverified, user_confirmed, conflicting, rejected
            $table->string('status')->default('unverified');

            $table->timestamps();

            // Makes "find all phone numbers for this business" fast.
            $table->index(['business_id', 'field_name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('business_facts');
    }
};