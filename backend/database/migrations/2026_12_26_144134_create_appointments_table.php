
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('appointments', function (Blueprint $table) {
            $table->id();

            $table->string('booking_reference', 40)->unique();

            $table->foreignId('patient_id')
                ->constrained('patients')
                ->restrictOnDelete();

            $table->foreignId('service_id')
                ->constrained('services')
                ->restrictOnDelete();

            $table->foreignId('time_slot_id')
                ->nullable()
                ->constrained('time_slots')
                ->restrictOnDelete();

            $table->foreignId('created_by_user_id')
                ->nullable()
                ->constrained('users')
                ->restrictOnDelete();

            $table->string('booking_type', 30);
            $table->string('booking_channel', 30);
            $table->string('status', 30)->default('pending');

            $table->date('preferred_date')->nullable();
            $table->dateTime('scheduled_at')->nullable();

            $table->string('locale', 5)->default('en');

            $table->uuid('submission_token')->nullable()->unique();

            // Preserve patient details as they were at booking time.
            $table->string('patient_name_snapshot');
            $table->string('patient_phone_snapshot', 20);
            $table->string('patient_email_snapshot')->nullable();

            $table->text('notes')->nullable();

            $table->timestamps();

            $table->index(['patient_id', 'status']);
            $table->index(['time_slot_id', 'status']);
            $table->index(['service_id', 'status']);
            $table->index(['scheduled_at', 'status']);
            $table->index('preferred_date');
            $table->index('booking_type');
            $table->index('booking_channel');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('appointments');
    }
};
