<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            // Relative paths on the public disk. The thumbnail is generated on
            // upload so list screens never load the full-size image.
            $table->string('image_path')->nullable()->after('barcode');
            $table->string('thumbnail_path')->nullable()->after('image_path');
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn(['image_path', 'thumbnail_path']);
        });
    }
};
