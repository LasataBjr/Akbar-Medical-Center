<?php

namespace App\Services;

use App\Models\Appointment;
use App\Models\TimeSlot;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AppointmentStatusService
{
    /**
     * Define the permitted appointment status transitions.
     */
    private const TRANSITIONS = [
        'pending' => [
            'confirmed',
            'rejected',
            'cancelled',
        ],

        'confirmed' => [
            'checked_in',
            'cancelled',
            'no_show',
        ],

        'checked_in' => [
            'completed',
            'cancelled',
        ],

        'completed' => [],
        'rejected' => [],
        'cancelled' => [],
        'no_show' => [],
    ];

    /**
     * Statuses that occupy appointment slot capacity.
     */
    private const OCCUPYING_STATUSES = [
        'pending',
        'confirmed',
        'checked_in',
        'completed',
        'no_show',
    ];

    /**
     * Change an appointment's status safely.
     */
    public function transition(
        int $appointmentId,
        string $newStatus,
        ?int $changedByUserId = null,
        ?string $reason = null
    ): Appointment {
        return DB::transaction(function () use (
            $appointmentId,
            $newStatus,
            $changedByUserId,
            $reason
        ) {
            $appointment = Appointment::query()
                ->lockForUpdate()
                ->findOrFail($appointmentId);

            $previousStatus = $appointment->status;

            $allowedStatuses = self::TRANSITIONS[$previousStatus] ?? [];

            if (!in_array($newStatus, $allowedStatuses, true)) {
                throw ValidationException::withMessages([
                    'status' => [
                        "Cannot change appointment status from {$previousStatus} to {$newStatus}.",
                    ],
                ]);
            }

            if ($newStatus === 'confirmed' && (! $appointment->scheduled_at || ! $appointment->time_slot_id)) {
                throw ValidationException::withMessages([
                    'scheduled_at' => 'Assign a time slot before confirming.',
                ]);
            }


            $appointment->status = $newStatus;
            $appointment->save();

            $appointment->statusHistories()->create([
                'previous_status' => $previousStatus,
                'new_status' => $newStatus,
                'changed_by_user_id' => $changedByUserId,
                'reason' => $reason,
                'previous_scheduled_at' => $appointment->scheduled_at,
                'new_scheduled_at' => $appointment->scheduled_at,
            ]);

            if (in_array($newStatus, ['confirmed', 'rejected', 'cancelled'], true)) {
                DB::afterCommit(function () use ($appointment, $newStatus) {
                    app(NotificationService::class)->queue(
                        $appointment,
                        $newStatus
                    );
                });
            }

            return $appointment->fresh([
                'patient',
                'service',
                'timeSlot',
                'statusHistories',
            ]);
        });
    }

    /**
     * Reschedule an appointment to another available slot.
     *
     * Rescheduling does not change the appointment status.
     * It records the old and new scheduled times in history.
     */
    public function reschedule(
        int $appointmentId,
        int $newTimeSlotId,
        ?int $changedByUserId = null,
        ?string $reason = null
    ): Appointment {
        return DB::transaction(function () use (
            $appointmentId,
            $newTimeSlotId,
            $changedByUserId,
            $reason
        ) {
            $appointment = Appointment::query()
                ->lockForUpdate()
                ->findOrFail($appointmentId);

            if (!in_array($appointment->status, [
                'pending',
                'confirmed',
            ], true)) {
                throw ValidationException::withMessages([
                    'appointment' => [
                        'Only pending or confirmed appointments can be rescheduled.',
                    ],
                ]);
            }

            $newSlot = TimeSlot::query()
                ->lockForUpdate()
                ->findOrFail($newTimeSlotId);

            if ((int) $newSlot->service_id !== (int) $appointment->service_id) {
                throw ValidationException::withMessages([
                    'time_slot_id' => [
                        'The selected slot does not belong to this service.',
                    ],
                ]);
            }

            if (!$newSlot->is_available) {
                throw ValidationException::withMessages([
                    'time_slot_id' => [
                        'The selected slot is not available.',
                    ],
                ]);
            }

            if ($newSlot->start_at->lte(now(config('app.timezone')))) {
                throw ValidationException::withMessages([
                    'time_slot_id' => [
                        'The selected slot must be in the future.',
                    ],
                ]);
            }

            if ((int) $appointment->time_slot_id === (int) $newSlot->id) {
                throw ValidationException::withMessages([
                    'time_slot_id' => [
                        'The appointment already uses this slot.',
                    ],
                ]);
            }

            $occupiedCount = Appointment::query()
                ->where('time_slot_id', $newSlot->id)
                ->whereIn('status', self::OCCUPYING_STATUSES)
                ->count();

            if ($occupiedCount >= $newSlot->capacity) {
                throw ValidationException::withMessages([
                    'time_slot_id' => [
                        'The selected slot has no remaining capacity.',
                    ],
                ]);
            }

            $previousScheduledAt = $appointment->scheduled_at;
            $previousStatus = $appointment->status;

            $appointment->time_slot_id = $newSlot->id;
            $appointment->scheduled_at = $newSlot->start_at;
            $appointment->save();

            $appointment->statusHistories()->create([
                'previous_status' => $previousStatus,
                'new_status' => $previousStatus,
                'changed_by_user_id' => $changedByUserId,
                'reason' => $reason ?? 'Appointment rescheduled.',
                'previous_scheduled_at' => $previousScheduledAt,
                'new_scheduled_at' => $newSlot->start_at,
            ]);

            DB::afterCommit(function () use ($appointment) {
                app(NotificationService::class)->queue(
                    $appointment,
                    'rescheduled'
                );
            });

            return $appointment->fresh([
                'patient',
                'service',
                'timeSlot',
                'statusHistories',
            ]);
        });
    }

    public function lockOpenSlot(int $slotId, int $serviceId): TimeSlot
    {
        $slot = TimeSlot::query()
            ->lockForUpdate()
            ->find($slotId);

        if (
            ! $slot ||
            (int) $slot->service_id !== $serviceId ||
            ! $slot->is_available ||
            $slot->start_at->isPast()
        ) {
            throw ValidationException::withMessages([
                'time_slot_id' => [
                    'This time is not available.',
                ],
            ]);
        }

        $occupiedCount = Appointment::query()
            ->where('time_slot_id', $slot->id)
            ->whereIn('status', self::OCCUPYING_STATUSES)
            ->count();

        if ($occupiedCount >= $slot->capacity) {
            throw ValidationException::withMessages([
                'time_slot_id' => [
                    'This time slot has reached its booking capacity.',
                ],
            ]);
        }

        return $slot;
    }

    public function history(Appointment $appointment, ?string $from, string $to,
        ?int $userId, ?string $reason = null, $oldTime = null, $newTime = null): void
    {
        $appointment->statusHistories()->create([
            'previous_status' => $from,
            'new_status' => $to,
            'changed_by_user_id' => $userId,
            'reason' => $reason,
            'previous_scheduled_at' => $oldTime,
            'new_scheduled_at' => $newTime,
        ]);
    }
}
