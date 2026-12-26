<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AppointmentStatusHistory extends Model
{
    use HasFactory;

    const UPDATED_AT = null;

    protected $fillable = [
        'appointment_id',
        'previous_status',
        'new_status',
        'changed_by_user_id',
        'reason',
        'previous_scheduled_at',
        'new_scheduled_at',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'previous_scheduled_at' => 'datetime',
            'new_scheduled_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }

    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class);
    }

    public function changedBy(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'changed_by_user_id'
        );
    }
}
