
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('patient_consents', function (Blueprint $table) {
            $table->id();

            $table->foreignId('patient_id')
                ->constrained('patients')
                ->restrictOnDelete();

            $table->foreignId('appointment_id')
                ->nullable()
                ->constrained('appointments')
                ->restrictOnDelete();

            $table->string('consent_type', 40);
            $table->string('consent_method', 30);
            $table->string('notice_version', 30);

            $table->enum('consent_status', [
                'accepted',
                'declined',
            ]);

            $table->timestamp('consented_at')->nullable();

            $table->foreignId('recorded_by_user_id')
                ->nullable()
                ->constrained('users')
                ->restrictOnDelete();

            $table->text('notes')->nullable();

            $table->timestamps();

            $table->index(['patient_id', 'consent_type']);
            $table->index('appointment_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('patient_consents');
    }
};
