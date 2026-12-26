<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
    use HasFactory, Notifiable, HasRoles;

    protected $fillable = [
        'name',
        'email',
        'phone',
        'password',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'last_login_at' => 'datetime',
        ];
    }

    public function createdAppointments(): HasMany
    {
        return $this->hasMany(Appointment::class, 'created_by_user_id');
    }

    public function updatedServiceCategories(): HasMany
    {
        return $this->hasMany(ServiceCategory::class, 'updated_by_user_id');
    }

    public function createdScheduleExceptions(): HasMany
    {
        return $this->hasMany(ScheduleException::class, 'created_by_user_id');
    }

    public function appointmentStatusChanges(): HasMany
    {
        return $this->hasMany(AppointmentStatusHistory::class, 'changed_by_user_id');
    }

    public function recordedConsents(): HasMany
    {
        return $this->hasMany(PatientConsent::class, 'recorded_by_user_id');
    }

    public function recordedNotifications(): HasMany
    {
        return $this->hasMany(NotificationLog::class, 'recorded_by_user_id');
    }

    public function updatedContentPages(): HasMany
    {
        return $this->hasMany(ContentPage::class, 'updated_by_user_id');
    }

    public function handledContactMessages(): HasMany
    {
        return $this->hasMany(ContactMessage::class, 'handled_by_user_id');
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(AuditLog::class, 'user_id');
    }

    public function updatedProjectSettings(): HasMany
    {
        return $this->hasMany(ProjectSetting::class, 'updated_by_user_id');
    }

    public function projectStatusChanges(): HasMany
    {
        return $this->hasMany(ProjectStatusHistory::class, 'changed_by_user_id');
    }
}
