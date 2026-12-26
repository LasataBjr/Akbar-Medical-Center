
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notification_logs', function (Blueprint $table) {
            $table->id();

            $table->foreignId('appointment_id')
                ->nullable()
                ->constrained('appointments')
                ->restrictOnDelete();

            $table->foreignId('patient_id')
                ->constrained('patients')
                ->restrictOnDelete();

            $table->foreignId('recorded_by_user_id')
                ->nullable()
                ->constrained('users')
                ->restrictOnDelete();

            $table->string('notification_type', 50);
            $table->string('channel', 20);
            $table->string('recipient');
            $table->string('status', 30);

            $table->string('provider_reference')->nullable();
            $table->text('failure_reason')->nullable();
            $table->string('call_outcome', 50)->nullable();

            $table->timestamp('attempted_at');

            $table->timestamps();

            $table->index(['appointment_id', 'channel']);
            $table->index(['patient_id', 'attempted_at']);
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notification_logs');
    }
};
