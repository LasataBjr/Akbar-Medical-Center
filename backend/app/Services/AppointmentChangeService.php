<?php

namespace App\Services;

use App\Models\Appointment;
use App\Models\AppointmentChangeRequest;
use App\Models\TimeSlot;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class AppointmentChangeService
{
    public function __construct(
        private PatientService $patients,
        private AppointmentStatusService $statuses,
    ) {}

    public function submit(array $data): AppointmentChangeRequest
    {
        $input = Validator::make($data, [
            'booking_reference' => ['required', 'string', 'max:40'],
            'phone' => ['required', 'string', 'max:20'],
            'request_type' => ['required', 'in:cancel,reschedule'],
            'time_slot_id' => ['required_if:request_type,reschedule', 'nullable', 'integer'],
            'reason' => ['nullable', 'string', 'max:2000'],
        ])->validate();

        return DB::transaction(function () use ($input) {
            $appointment = Appointment::query()
                ->with('patient')
                ->where('booking_reference', $input['booking_reference'])
                ->lockForUpdate()
                ->first();

            if (!$appointment) {
                throw ValidationException::withMessages([
                    'booking_reference' => 'The appointment details could not be verified.',
                ]);
            }

            $submittedPhone = $this->patients->normalizePhone($input['phone']);

            $storedPhone = $this->patients->normalizePhone(
                $appointment->patient_phone_snapshot
            );

            $patientPhone = $this->patients->normalizePhone(
                $appointment->patient->phone
            );

            if (
                !hash_equals($storedPhone, $submittedPhone)
                || !hash_equals($patientPhone, $submittedPhone)
            ) {
                throw ValidationException::withMessages([
                    'phone' => 'The appointment details could not be verified.',
                ]);
            }

            if (!in_array($appointment->status, [
                'pending',
                'confirmed',
            ], true)) {
                throw ValidationException::withMessages([
                    'appointment' => 'This appointment cannot be changed.',
                ]);
            }

            $existingRequest = AppointmentChangeRequest::query()
                ->where('appointment_id', $appointment->id)
                ->where('status', 'pending')
                ->exists();

            if ($existingRequest) {
                throw ValidationException::withMessages([
                    'request' => 'A change request is already awaiting reception review.',
                ]);
            }

            $slot = null;

            if ($input['request_type'] === 'reschedule') {
                $slot = TimeSlot::query()
                    ->whereKey($input['time_slot_id'])
                    ->where('service_id', $appointment->service_id)
                    ->where('is_available', true)
                    ->where('start_at', '>', now(config('app.timezone')))
                    ->whereHas('service', function ($query) {
                        $query->where('is_active', true)
                            ->whereHas('category', function ($categoryQuery) {
                                $categoryQuery->where('is_active', true);
                            });
                    })
                    ->first();

                if (!$slot) {
                    throw ValidationException::withMessages([
                        'time_slot_id' => 'Select a valid future slot for this service.',
                    ]);
                }
            }

            return AppointmentChangeRequest::create([
                'appointment_id' => $appointment->id,
                'request_type' => $input['request_type'],
                'requested_time_slot_id' => $slot?->id,
                'requested_date' => $slot?->start_at->toDateString(),
                'patient_phone' => $submittedPhone,
                'verification_method' => 'booking_reference_and_phone',
                'verified_at' => now(),
                'status' => 'pending',
                'reason' => $input['reason'] ?? null,
            ]);
        }, 3);
    }

    public function review(
        int $requestId,
        string $decision,
        int $staffUserId,
        ?string $reviewNotes = null
    ): AppointmentChangeRequest {
        if (!in_array($decision, ['approved', 'rejected'], true)) {
            throw ValidationException::withMessages([
                'decision' => 'Choose approved or rejected.',
            ]);
        }

        return DB::transaction(function () use (
            $requestId,
            $decision,
            $staffUserId,
            $reviewNotes
        ) {
            $changeRequest = AppointmentChangeRequest::query()
                ->lockForUpdate()
                ->findOrFail($requestId);

            if ($changeRequest->status !== 'pending') {
                throw ValidationException::withMessages([
                    'request' => 'This request has already been reviewed.',
                ]);
            }

            $appointment = Appointment::findOrFail(
                $changeRequest->appointment_id
            );

            if ($decision === 'approved') {
                if ($changeRequest->request_type === 'cancel') {
                    $this->statuses->transition(
                        $appointment->id,
                        'cancelled',
                        $staffUserId,
                        $changeRequest->reason ?? 'Patient cancellation request approved.'
                    );
                } elseif ($changeRequest->request_type === 'reschedule') {

                    if (! $changeRequest->requested_time_slot_id) {
                        throw ValidationException::withMessages([
                            'request' => 'The requested destination slot is missing.',
                        ]);
                    }

                    $this->statuses->reschedule(
                        $appointment->id,
                        (int) $changeRequest->requested_time_slot_id,
                        $staffUserId,
                        $changeRequest->reason ?? 'Patient rescheduling request approved.'
                    );

                } else {
                    throw ValidationException::withMessages([
                        'request' => 'Unsupported appointment change request type.',
                    ]);
                }
            }

            $changeRequest->status = $decision;
            $changeRequest->reviewed_by_user_id = $staffUserId;
            $changeRequest->reviewed_at = now();
            $changeRequest->review_notes = $reviewNotes;
            $changeRequest->save();

            return $changeRequest->fresh([
                'appointment',
                'requestedTimeSlot',
                'reviewedBy',
            ]);
        }, 3);
    }
}
