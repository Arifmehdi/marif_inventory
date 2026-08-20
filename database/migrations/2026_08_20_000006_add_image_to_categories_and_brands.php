<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['categories', 'brands'] as $table) {
            Schema::table($table, function (Blueprint $table) {
                $table->string('image_path')->nullable()->after('slug');
                $table->string('thumbnail_path')->nullable()->after('image_path');
            });
        }
    }

    public function down(): void
    {
        foreach (['categories', 'brands'] as $table) {
            Schema::table($table, function (Blueprint $table) {
                $table->dropColumn(['image_path', 'thumbnail_path']);
            });
        }
    }
};
