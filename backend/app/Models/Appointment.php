<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Appointment extends Model
{
    use HasFactory;

    protected $fillable = [
        'patient_id',
        'service_id',
        'time_slot_id',
        'created_by_user_id',
        'booking_type',
        'booking_channel',
        'preferred_date',
        'scheduled_at',
        'locale',
        'submission_token',
        'patient_name_snapshot',
        'patient_phone_snapshot',
        'patient_email_snapshot',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'preferred_date' => 'date',
            'scheduled_at' => 'datetime',
        ];
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    public function timeSlot(): BelongsTo
    {
        return $this->belongsTo(TimeSlot::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'created_by_user_id'
        );
    }

    public function statusHistories(): HasMany
    {
        return $this->hasMany(
            AppointmentStatusHistory::class
        );
    }

    public function consents(): HasMany
    {
        return $this->hasMany(PatientConsent::class);
    }

    public function notificationLogs(): HasMany
    {
        return $this->hasMany(NotificationLog::class);
    }

    protected static function booted(): void
    {
        static::creating(function (Appointment $appointment) {
            if (blank($appointment->booking_reference)) {
                do {
                    $reference = 'AMC-' . now()->format('Ymd')
                        . '-' . Str::upper(Str::random(8));
                } while (
                    static::where('booking_reference', $reference)->exists()
                );

                $appointment->booking_reference = $reference;
            }
        });
    }
}
