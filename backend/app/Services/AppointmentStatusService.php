<?php

namespace App\Services;

use App\Models\Appointment;
use App\Models\TimeSlot;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AppointmentStatusService
{
    /**
     * Permitted status changes.
     * Statuses not listed are final.
     */
    private const TRANSITIONS = [
        'pending' => ['confirmed', 'rejected', 'cancelled'],
        'confirmed' => ['checked_in', 'cancelled', 'no_show'],
        'checked_in' => ['completed', 'cancelled'],
    ];

    /**
     * Appointment statuses that occupy slot capacity.
     */
    private const OCCUPYING_STATUSES = [
        'pending',
        'confirmed',
        'checked_in',
        'completed',
        'no_show',
    ];

    /**
     * Change an appointment's status.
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
            $appointment = $this->lockAppointment($appointmentId);

            $previousStatus = $appointment->status;

            if (!in_array(
                $newStatus,
                self::TRANSITIONS[$previousStatus] ?? [],
                true
            )) {
                $this->fail(
                    'status',
                    "Cannot change appointment status from {$previousStatus} to {$newStatus}."
                );
            }

            if (
                $newStatus === 'confirmed'
                && (!$appointment->scheduled_at || !$appointment->time_slot_id)
            ) {
                $this->fail(
                    'scheduled_at',
                    'Assign a time slot before confirming.'
                );
            }

            $appointment->status = $newStatus;
            $appointment->save();

            $this->history(
                $appointment,
                $previousStatus,
                $newStatus,
                $changedByUserId,
                $reason,
                $appointment->scheduled_at,
                $appointment->scheduled_at
            );

            if (in_array($newStatus, [
                'confirmed',
                'rejected',
                'cancelled',
            ], true)) {
                $this->notifyAfterCommit($appointment, $newStatus);
            }

            return $this->reload($appointment);
        }, 3);
    }

    /**
     * Assign the first slot to a pending manual appointment request.
     *
     * This is not a reschedule because the appointment previously
     * had no assigned slot.
     *
     * Reception may assign a slot that has started, provided it
     * has not ended and still has capacity.
     */
    public function assignSlot(
        int $appointmentId,
        int $slotId,
        int $staffUserId
    ): Appointment {
        return DB::transaction(function () use (
            $appointmentId,
            $slotId,
            $staffUserId
        ) {
            $appointment = $this->lockAppointment($appointmentId);

            if (
                $appointment->status !== 'pending'
                || $appointment->time_slot_id !== null
            ) {
                $this->fail(
                    'appointment',
                    'Only a pending request without a slot can be assigned one.'
                );
            }

            $slot = $this->lockOpenSlot(
                $slotId,
                (int) $appointment->service_id,
                true
            );

            $previousStatus = $appointment->status;

            $appointment->time_slot_id = $slot->id;
            $appointment->scheduled_at = $slot->start_at;
            $appointment->save();

            // Record the first slot assignment separately.
            $this->history(
                $appointment,
                $previousStatus,
                $previousStatus,
                $staffUserId,
                'First time slot assigned to manual request.',
                null,
                $slot->start_at
            );

            // Confirm the appointment after assigning its slot.
            $appointment->status = 'confirmed';
            $appointment->save();

            $this->history(
                $appointment,
                'pending',
                'confirmed',
                $staffUserId,
                'Manual appointment request confirmed after slot assignment.',
                $slot->start_at,
                $slot->start_at
            );

            // Send confirmation only after the transaction commits.
            $this->notifyAfterCommit($appointment, 'confirmed');

            return $this->reload($appointment);
        }, 3);
    }

    /**
     * Move an appointment that already has a slot.
     *
     * The appointment status remains unchanged.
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
            $appointment = $this->lockAppointment($appointmentId);

            if (!in_array($appointment->status, [
                'pending',
                'confirmed',
            ], true)) {
                $this->fail(
                    'appointment',
                    'Only pending or confirmed appointments can be rescheduled.'
                );
            }

            if (!$appointment->time_slot_id) {
                $this->fail(
                    'appointment',
                    'This request has no slot yet. Assign one instead.'
                );
            }

            if ((int) $appointment->time_slot_id === $newTimeSlotId) {
                $this->fail(
                    'time_slot_id',
                    'The appointment already uses this slot.'
                );
            }

            // Staff may use a started slot if it has not ended.
            $allowStarted = $changedByUserId !== null;

            $slot = $this->lockOpenSlot(
                $newTimeSlotId,
                (int) $appointment->service_id,
                $allowStarted
            );

            $previousScheduledAt = $appointment->scheduled_at;
            $previousStatus = $appointment->status;

            $appointment->time_slot_id = $slot->id;
            $appointment->scheduled_at = $slot->start_at;
            $appointment->save();

            $this->history(
                $appointment,
                $previousStatus,
                $previousStatus,
                $changedByUserId,
                $reason ?? 'Appointment rescheduled.',
                $previousScheduledAt,
                $slot->start_at
            );

            $this->notifyAfterCommit($appointment, 'rescheduled');

            return $this->reload($appointment);
        }, 3);
    }

    /**
     * Lock a slot and verify that it has available capacity.
     *
     * Must be called inside a database transaction.
     *
     * $allowStarted:
     * - false: slot must not have started (online booking).
     * - true: slot may have started but must not have ended (staff booking).
     */
    public function lockOpenSlot(
        int $slotId,
        int $serviceId,
        bool $allowStarted = false
    ): TimeSlot {
        $slot = TimeSlot::query()
            ->lockForUpdate()
            ->find($slotId);

        if (
            !$slot
            || (int) $slot->service_id !== $serviceId
            || !$slot->is_available
            || (
                $allowStarted
                    ? $slot->end_at->isPast()
                    : $slot->start_at->isPast()
            )
        ) {
            $this->fail(
                'time_slot_id',
                'This time is not available.'
            );
        }

        /*
         * The slot row is locked before counting appointments.
         * Other booking requests using this method must wait for
         * this transaction to finish before checking capacity.
         */
        $occupied = Appointment::query()
            ->where('time_slot_id', $slot->id)
            ->whereIn('status', self::OCCUPYING_STATUSES)
            ->lockForUpdate()
            ->count();

        if ($occupied >= $slot->capacity) {
            $this->fail(
                'time_slot_id',
                'This time slot has reached its booking capacity.'
            );
        }

        return $slot;
    }

    /**
     * Record appointment status or scheduling history.
     */
    public function history(
        Appointment $appointment,
        ?string $from,
        string $to,
        ?int $userId,
        ?string $reason = null,
        $oldTime = null,
        $newTime = null
    ): void {
        $appointment->statusHistories()->create([
            'previous_status' => $from,
            'new_status' => $to,
            'changed_by_user_id' => $userId,
            'reason' => $reason,
            'previous_scheduled_at' => $oldTime,
            'new_scheduled_at' => $newTime,
        ]);
    }

    /**
     * Lock an appointment before modifying it.
     */
    private function lockAppointment(int $id): Appointment
    {
        return Appointment::query()
            ->lockForUpdate()
            ->findOrFail($id);
    }

    /**
     * Reload appointment relationships.
     */
    private function reload(Appointment $appointment): Appointment
    {
        return $appointment->fresh([
            'patient',
            'service',
            'timeSlot',
            'statusHistories',
        ]);
    }

    /**
     * Queue notifications only after the transaction commits.
     */
    private function notifyAfterCommit(
        Appointment $appointment,
        string $type
    ): void {
        DB::afterCommit(function () use ($appointment, $type) {
            app(NotificationService::class)->queue(
                $appointment,
                $type
            );
        });
    }

    /**
     * Throw a validation error.
     */
    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([
            $field => [$message],
        ]);
    }
}
