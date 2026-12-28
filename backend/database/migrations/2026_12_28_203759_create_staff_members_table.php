
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('staff_members', function (Blueprint $table) {
            $table->id();

            $table->string('name');
            $table->string('position');

            $table->string('image_path')->nullable();
            $table->string('image_alt')->nullable();

            $table->unsignedInteger('sort_order')->default(0);

            $table->boolean('is_active')->default(true);
            $table->boolean('is_published')->default(false);

            $table->timestamp('published_at')->nullable();

            $table->timestamps();

            $table->index([
                'is_active',
                'is_published',
                'sort_order',
            ]);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_members');
    }
};
