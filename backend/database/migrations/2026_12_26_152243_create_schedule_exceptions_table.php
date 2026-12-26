
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('schedule_exceptions', function (Blueprint $table) {
            $table->id();

            $table->foreignId('service_id')
                ->nullable()
                ->constrained('services')
                ->restrictOnDelete();

            $table->date('exception_date');

            $table->enum('exception_type', [
                'closed_all_day',
                'partial_closure',
                'modified_hours',
            ]);

            // Used only for partial closures.
            $table->time('closed_from')->nullable();
            $table->time('closed_until')->nullable();

            // Used only when replacing normal operating hours.
            $table->time('replacement_start_time')->nullable();
            $table->time('replacement_end_time')->nullable();

            $table->string('reason')->nullable();

            $table->foreignId('created_by_user_id')
                ->nullable()
                ->constrained('users')
                ->restrictOnDelete();

            $table->timestamps();

            $table->index(['exception_date', 'service_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('schedule_exceptions');
    }
};
