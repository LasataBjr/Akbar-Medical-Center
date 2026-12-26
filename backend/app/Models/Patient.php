<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Patient extends Model
{
    use HasFactory;

    protected $fillable = [
        'patient_code',
        'full_name',
        'phone',
        'email',
        'gender',
        'date_of_birth',
        'address',
        'merged_into_patient_id',
    ];

    protected function casts(): array
    {
        return [
            'date_of_birth' => 'date',
        ];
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
