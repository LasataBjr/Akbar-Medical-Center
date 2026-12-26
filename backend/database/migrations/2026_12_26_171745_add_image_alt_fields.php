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
        Schema::table('services', function (Blueprint $table) {
            $table->string('image_alt_en')->nullable();
            $table->string('image_alt_ne')->nullable();
        });

        Schema::table('content_pages', function (Blueprint $table) {
            $table->string('featured_image_alt_en')->nullable();
            $table->string('featured_image_alt_ne')->nullable();

            $table->string('banner_image_alt_en')->nullable();
            $table->string('banner_image_alt_ne')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('services', function (Blueprint $table) {
            $table->dropColumn([
                'image_alt_en',
                'image_alt_ne',
            ]);
        });

        Schema::table('content_pages', function (Blueprint $table) {
            $table->dropColumn([
                'featured_image_alt_en',
                'featured_image_alt_ne',
                'banner_image_alt_en',
                'banner_image_alt_ne',
            ]);
        });
    }

};
