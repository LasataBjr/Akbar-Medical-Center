<?php

namespace App\Services;

use App\Models\Appointment;
use App\Models\Service;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class AppointmentBookingService
{
    public function __construct(
        private PatientService $patients,
        private ConsentService $consents,
        private AppointmentStatusService $statuses,
        private NotificationService $notifications,
    ) {}

    public function create(
        array $data,
        ?int $staffUserId = null
    ): Appointment {
        $validated = Validator::make($data, [
            'booking_type' => ['required', 'in:slot,manual_request'],
            'booking_channel' => ['required', 'in:online,walk_in,phone'],

            'time_slot_id' => [
                'required_if:booking_type,slot',
                'nullable',
                'integer',
            ],

            'service_id' => [
                'required_if:booking_type,manual_request',
                'nullable',
                'integer',
                'exists:services,id',
            ],

            'preferred_date' => [
                'required_if:booking_type,manual_request',
                'nullable',
                'date',
                'after_or_equal:today',
            ],

            'locale' => ['nullable', 'in:en,ne'],
            'submission_token' => ['nullable', 'uuid'],
            'notes' => ['nullable', 'string', 'max:5000'],

            'patient' => ['required', 'array'],
            'patient.full_name' => ['required', 'string', 'max:255'],
            'patient.phone' => ['required', 'string', 'max:20'],
            'patient.email' => ['nullable', 'email', 'max:255'],
            'patient.gender' => ['nullable', 'string', 'max:20'],
            'patient.date_of_birth' => ['nullable', 'date', 'before_or_equal:today'],
            'patient.address' => ['nullable', 'string'],

            'consent' => ['required', 'array'],
            'consent.consent_status' => ['required', 'in:accepted,declined'],

            'marketing_consent' => ['sometimes', 'array'],
            'marketing_consent.was_asked' => ['sometimes', 'boolean'],
            'marketing_consent.answer' => ['nullable', 'in:accepted,declined'],
        ])->validate();

        $channel = $validated['booking_channel'];

        if ($channel !== 'online' && !$staffUserId) {
            throw ValidationException::withMessages([
                'booking_channel' => 'A staff account is required for reception bookings.',
            ]);
        }

        if ($channel === 'online' && $validated['consent']['consent_status'] !== 'accepted') {
            throw ValidationException::withMessages([
                'consent' => 'Appointment-processing consent is required.',
            ]);
        }

        if (
            isset($validated['submission_token'])
            && $existing = Appointment::where(
                'submission_token',
                $validated['submission_token']
            )->with([
                'patient',
                'service',
                'timeSlot',
                'consents',
            ])->first()
        ) {
            return $existing;
        }
        
        return DB::transaction(function () use (
            $validated,
            $staffUserId
        ) {
            $slot = null;
            $service = null;

            if ($validated['booking_type'] === 'slot') {
                $candidate = \App\Models\TimeSlot::find(
                    $validated['time_slot_id']
                );

                if (!$candidate) {
                    throw ValidationException::withMessages([
                        'time_slot_id' => 'The selected slot does not exist.',
                    ]);
                }

                $service = Service::query()
                    ->whereKey($candidate->service_id)
                    ->where('is_active', true)
                    ->whereHas('category', fn ($q) => $q->where('is_active', true))
                    ->first();

                if (!$service) {
                    throw ValidationException::withMessages([
                        'service' => 'This service is not available.',
                    ]);
                }

                $slot = $this->statuses->lockOpenSlot(
                    (int) $candidate->id,
                    (int) $service->id
                );
            } 

            if ($validated['booking_type'] === 'manual_request') {
                $service = Service::query()
                    ->whereKey($validated['service_id'] ?? null)
                    ->where('is_active', true)
                    ->whereHas('category', fn ($q) => $q->where('is_active', true))
                    ->first();

                if (!$service) {
                    throw ValidationException::withMessages([
                        'service_id' => 'Select an available service.',
                    ]);
                }
            }

            $patient = $this->patients->createForGuestBooking(
                $validated['patient']
            );

            $appointment = new Appointment([
                'patient_id' => $patient->id,
                'service_id' => $service->id,
                'time_slot_id' => $slot?->id,
                'created_by_user_id' => $staffUserId,
                'booking_type' => $validated['booking_type'],
                'booking_channel' => $validated['booking_channel'],
                'preferred_date' => $validated['booking_type'] === 'manual_request'
                    ? $validated['preferred_date']
                    : $slot->start_at->toDateString(),
                'scheduled_at' => $slot?->start_at,
                'locale' => $validated['locale'] ?? 'en',
                'submission_token' => $validated['submission_token'] ?? null,
                'patient_name_snapshot' => $patient->full_name,
                'patient_phone_snapshot' => $patient->phone,
                'patient_email_snapshot' => $patient->email,
                'notes' => $validated['notes'] ?? null,
            ]);

            // Set status separately because it is not mass assignable
            $appointment->status = 'pending';

            $appointment->save();

            $consentMethod = match ($validated['booking_channel']) {
                'online' => 'online',
                'walk_in' => 'in_person',
                'phone' => 'phone',
            };

            $this->consents->recordAppointmentConsent(
                $patient,
                [
                    'consent_method' => $consentMethod,
                    'consent_status' => $validated['consent']['consent_status'],
                    'notice_version' => config('clinic.privacy_notice_version'),
                ],
                $appointment,
                $staffUserId
            );

            if (isset($validated['marketing_consent'])) {
                $marketing = $validated['marketing_consent'];

                $this->consents->recordMarketingConsent(
                    $patient,
                    [
                        'was_asked' => $marketing['was_asked'] ?? false,
                        'answer' => $marketing['answer'] ?? null,
                        'consent_method' => $consentMethod,
                        'notice_version' => config('clinic.privacy_notice_version'),
                    ],
                    $appointment,
                    $staffUserId
                );
            }

            $this->statuses->history($appointment, null, 'pending', $staffUserId, null, null, $appointment->scheduled_at);

            if ($slot && ! $service->requires_confirmation) {
                $this->statuses->transition(
                    $appointment->id,
                    'confirmed',
                    $staffUserId,
                    'Automatic confirmation'
                );

                $appointment->refresh();
            } else {
                    $this->notifications->queue($appointment, 'received');
            }

            return $appointment->load([
                'patient',
                'service',
                'timeSlot',
                'consents',
            ]);
        }, 3);
    }
}
