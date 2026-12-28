<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Patient extends Model
{
    use HasFactory;

    protected $fillable = [
        'full_name',
        'phone',
        'email',
        'gender',
        'date_of_birth',
        'address',
    ];

    protected function casts(): array
    {
        return [
            'date_of_birth' => 'date',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Patient $patient) {
            if (blank($patient->patient_code)) {
                do {
                    $code = 'AMC-' . now()->format('Ymd')
                        . '-' . Str::upper(Str::random(6));
                } while (static::where('patient_code', $code)->exists());

                $patient->patient_code = $code;
            }
        });
    }

    public function appointments(): HasMany
    {
        return $this->hasMany(Appointment::class);
    }

    public function consents(): HasMany
    {
        return $this->hasMany(PatientConsent::class);
    }

    public function mergedInto(): BelongsTo
    {
        return $this->belongsTo(
            Patient::class,
            'merged_into_patient_id'
        );
    }

    public function mergedPatients(): HasMany
    {
        return $this->hasMany(
            Patient::class,
            'merged_into_patient_id'
        );
    }

    public function notificationLogs(): HasMany
    {
        return $this->hasMany(NotificationLog::class);
    }
}
