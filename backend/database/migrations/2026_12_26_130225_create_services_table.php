<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('services', function (Blueprint $table) {
            $table->id();

            $table->foreignId('service_category_id')
                ->constrained('service_categories')
                ->restrictOnDelete();

            $table->string('name_en');
            $table->string('name_ne');
            $table->string('slug')->unique();

            $table->text('description_en')->nullable();
            $table->text('description_ne')->nullable();

            $table->string('image_path')->nullable();

            $table->unsignedSmallInteger('duration_minutes')->nullable();
            $table->boolean('requires_confirmation')->default(true);
            $table->text('preparation_en')->nullable();
            $table->text('preparation_ne')->nullable();

            $table->boolean('is_active')->default(true)->index();
            $table->unsignedSmallInteger('sort_order')->default(0);

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('services');
    }
};