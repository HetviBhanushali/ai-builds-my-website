<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('business_facts', function (Blueprint $table) {
            // A fingerprint (md5) of the normalized value. Two facts with the same
            // fingerprint are the same value, however it was written.
            $table->string('value_key', 32)->after('value')->index();

            // The line of text where we found the fact, so the user can check it.
            $table->text('evidence')->nullable()->after('value_key');
        });
    }

    public function down(): void
    {
        Schema::table('business_facts', function (Blueprint $table) {
            $table->dropIndex(['value_key']);
            $table->dropColumn(['value_key', 'evidence']);
        });
    }
};