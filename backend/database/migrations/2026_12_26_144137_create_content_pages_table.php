
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('content_pages', function (Blueprint $table) {
            $table->id();

            $table->string('slug')->unique();
            $table->string('page_type', 50);

            $table->string('featured_image_path')->nullable();
            $table->string('banner_image_path')->nullable();

            $table->boolean('is_published')->default(false);
            $table->timestamp('published_at')->nullable();

            $table->foreignId('updated_by_user_id')
                ->nullable()
                ->constrained('users')
                ->restrictOnDelete();

            $table->timestamps();

            $table->index(['page_type', 'is_published']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('content_pages');
    }
};
