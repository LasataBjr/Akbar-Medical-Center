<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('appointment_change_requests', function (Blueprint $table) {
            $table->id();

            $table->foreignId('appointment_id')
                ->constrained('appointments')
                ->restrictOnDelete();

            $table->string('request_type', 30);
            $table->foreignId('requested_time_slot_id')
                ->nullable()
                ->constrained('time_slots')
                ->restrictOnDelete();

            $table->date('requested_date')->nullable();

            $table->string('patient_phone', 20);
            $table->string('verification_method', 40);
            $table->timestamp('verified_at');

            $table->string('status', 30)->default('pending');
            $table->text('reason')->nullable();

            $table->foreignId('reviewed_by_user_id')
                ->nullable()
                ->constrained('users')
                ->restrictOnDelete();

            $table->timestamp('reviewed_at')->nullable();
            $table->text('review_notes')->nullable();

            $table->timestamps();

            $table->index(['appointment_id', 'status']);
            $table->index(['request_type', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('appointment_change_requests');
    }
};
