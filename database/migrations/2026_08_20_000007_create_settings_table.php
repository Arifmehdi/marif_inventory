<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('settings', function (Blueprint $table) {
            $table->id();

            // Dotted keys such as sales.tax_rate. The group is the part before
            // the dot, stored separately so a whole tab can be fetched cheaply.
            $table->string('key')->unique();
            $table->string('group')->index();

            // JSON-encoded so booleans and numbers survive the round trip
            // instead of coming back as the string "1".
            $table->text('value')->nullable();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('settings');
    }
};
