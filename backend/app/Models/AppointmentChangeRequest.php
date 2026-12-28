<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AppointmentChangeRequest extends Model
{
    use HasFactory;

    protected $fillable = [
        'appointment_id',
        'request_type',
        'requested_time_slot_id',
        'requested_date',
        'patient_phone',
        'verification_method',
        'verified_at',
        'status',
        'reason',
        'reviewed_by_user_id',
        'reviewed_at',
        'review_notes',
    ];

    protected function casts(): array
    {
        return [
            'requested_date' => 'date',
            'verified_at' => 'datetime',
            'reviewed_at' => 'datetime',
        ];
    }

    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class);
    }

    public function requestedTimeSlot(): BelongsTo
    {
        return $this->belongsTo(TimeSlot::class, 'requested_time_slot_id');
    }

    public function reviewedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by_user_id');
    }

    public function changeRequests(): HasMany
    {
        return $this->hasMany(AppointmentChangeRequest::class);
    }
}
