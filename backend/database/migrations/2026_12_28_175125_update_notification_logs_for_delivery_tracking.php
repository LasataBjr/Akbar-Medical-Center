
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // recordPhoneCallOutcome() currently stores reception call notes in failure_reason, 
    // even when the call wasn't a failure.
    public function up(): void
    {
        Schema::table('notification_logs', function (Blueprint $table) {
            $table->timestamp('attempted_at')
                ->nullable()
                ->change();

            $table->text('notes')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('notification_logs', function (Blueprint $table) {
            $table->dropColumn('notes');

            // Restore the original non-nullable definition.
            // Existing null values must be resolved before rollback.
            $table->timestamp('attempted_at')
                ->nullable(false)
                ->change();
        });
    }
};
