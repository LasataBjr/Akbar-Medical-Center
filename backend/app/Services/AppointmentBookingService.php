<?php

namespace App\Services;

use App\Models\Appointment;
use App\Models\Service;
use App\Models\TimeSlot;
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

    /**
     * Create an appointment for an online patient or reception staff.
     */
    public function create(
        array $data,
        ?int $staffUserId = null
    ): Appointment {
        $validated = Validator::make($data, [
            'booking_type' => [
                'required',
                'in:slot,manual_request',
            ],

            'booking_channel' => [
                'required',
                'in:online,walk_in,phone',
            ],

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

            // Existing patient selection (staff only).
            'patient_id' => [
                'nullable',
                'integer',
                'exists:patients,id',
                'prohibited_if:booking_channel,online',
            ],

            // New patient information.
            'patient' => [
                'required_without:patient_id',
                'array',
            ],

            'patient.full_name' => [
                'required_without:patient_id',
                'string',
                'max:255',
            ],

            'patient.phone' => [
                'required_without:patient_id',
                'string',
                'max:20',
            ],

            'patient.email' => [
                'nullable',
                'email',
                'max:255',
            ],

            'patient.gender' => [
                'nullable',
                'string',
                'max:20',
            ],

            'patient.date_of_birth' => [
                'nullable',
                'date',
                'before_or_equal:today',
            ],

            'patient.address' => [
                'nullable',
                'string',
            ],

            // Required appointment-processing consent.
            'consent' => [
                'required',
                'array',
            ],

            'consent.consent_status' => [
                'required',
                'in:accepted,declined',
            ],

            // Optional marketing consent.
            'marketing_consent' => [
                'sometimes',
                'array',
            ],

            'marketing_consent.was_asked' => [
                'sometimes',
                'boolean',
            ],

            'marketing_consent.answer' => [
                'nullable',
                'in:accepted,declined',
            ],
        ])->validate();

        $channel = $validated['booking_channel'];

        /*
         * Reception bookings must have an authenticated staff account.
         */
        if ($channel !== 'online' && !$staffUserId) {
            throw ValidationException::withMessages([
                'booking_channel' => [
                    'A staff account is required for reception bookings.',
                ],
            ]);
        }

        /*
         * Do not allow existing patient selection and new patient
         * information in the same request.
         */
        if (
            isset($validated['patient_id'])
            && array_key_exists('patient', $validated)
        ) {
            throw ValidationException::withMessages([
                'patient' => [
                    'Provide either an existing patient ID or new patient details, not both.',
                ],
            ]);
        }

        /*
         * Appointment-processing consent is mandatory for every channel.
         */
        if ($validated['consent']['consent_status'] !== 'accepted') {
            throw ValidationException::withMessages([
                'consent' => [
                    'Appointment-processing consent is required.',
                ],
            ]);
        }

        /*
         * Return the existing appointment for a repeated submission token.
         */
        if (isset($validated['submission_token'])) {
            $existing = Appointment::query()
                ->where(
                    'submission_token',
                    $validated['submission_token']
                )
                ->with([
                    'patient',
                    'service',
                    'timeSlot',
                    'consents',
                ])
                ->first();

            if ($existing) {
                return $existing;
            }
        }

        return DB::transaction(function () use (
            $validated,
            $staffUserId
        ) {
            $slot = null;
            $service = null;

            /*
             * 1. Validate and lock the selected time slot.
             */
            if ($validated['booking_type'] === 'slot') {
                $candidate = TimeSlot::find(
                    $validated['time_slot_id']
                );

                if (!$candidate) {
                    throw ValidationException::withMessages([
                        'time_slot_id' => [
                            'The selected slot does not exist.',
                        ],
                    ]);
                }

                $service = Service::query()
                    ->whereKey($candidate->service_id)
                    ->where('is_active', true)
                    ->whereHas(
                        'category',
                        fn ($query) => $query->where('is_active', true)
                    )
                    ->first();

                if (!$service) {
                    throw ValidationException::withMessages([
                        'service' => [
                            'This service is not available.',
                        ],
                    ]);
                }

                // Online bookings cannot use started slots.
                // Reception bookings can use started but unfinished slots.
                $allowStarted = $validated['booking_channel'] !== 'online';

                $slot = $this->statuses->lockOpenSlot(
                    (int) $candidate->id,
                    (int) $service->id,
                    $allowStarted
                );
            }

            /*
             * 2. Validate the service for a manual appointment request.
             */
            if ($validated['booking_type'] === 'manual_request') {
                $service = Service::query()
                    ->whereKey($validated['service_id'] ?? null)
                    ->where('is_active', true)
                    ->whereHas(
                        'category',
                        fn ($query) => $query->where('is_active', true)
                    )
                    ->first();

                if (!$service) {
                    throw ValidationException::withMessages([
                        'service_id' => [
                            'Select an available service.',
                        ],
                    ]);
                }
            }

            /*
             * 3. Select an existing patient or create a new patient.
             */
            if (isset($validated['patient_id'])) {
                $patient = $this->patients->findForStaffBooking(
                    (int) $validated['patient_id']
                );
            } else {
                $patient = $this->patients->createForGuestBooking(
                    $validated['patient']
                );
            }

            /*
             * 4. Create the appointment.
             */
            $appointment = new Appointment([
                'patient_id' => $patient->id,
                'service_id' => $service->id,
                'time_slot_id' => $slot?->id,
                'created_by_user_id' => $staffUserId,

                'booking_type' => $validated['booking_type'],
                'booking_channel' => $validated['booking_channel'],

                'preferred_date' =>
                    $validated['booking_type'] === 'manual_request'
                        ? $validated['preferred_date']
                        : $slot->start_at->toDateString(),

                'scheduled_at' => $slot?->start_at,

                'locale' => $validated['locale'] ?? 'en',

                'submission_token' =>
                    $validated['submission_token'] ?? null,

                // Preserve patient details at booking time.
                'patient_name_snapshot' => $patient->full_name,
                'patient_phone_snapshot' => $patient->phone,
                'patient_email_snapshot' => $patient->email,

                'notes' => $validated['notes'] ?? null,
            ]);

            $appointment->status = 'pending';
            $appointment->save();

            /*
             * 5. Determine how appointment-processing consent was obtained.
             */
            $consentMethod = match ($validated['booking_channel']) {
                'online' => 'online',
                'walk_in' => 'in_person',
                'phone' => 'phone',
            };

            /*
             * 6. Record appointment-processing consent.
             */
            $this->consents->recordAppointmentConsent(
                $patient,
                [
                    'consent_method' => $consentMethod,
                    'consent_status' =>
                        $validated['consent']['consent_status'],
                    'notice_version' =>
                        config('clinic.privacy_notice_version'),
                ],
                $appointment,
                $staffUserId
            );

            /*
             * 7. Record marketing consent separately, if applicable.
             */
            if (isset($validated['marketing_consent'])) {
                $marketing = $validated['marketing_consent'];

                $this->consents->recordMarketingConsent(
                    $patient,
                    [
                        'was_asked' => $marketing['was_asked'] ?? false,
                        'answer' => $marketing['answer'] ?? null,
                        'consent_method' => $consentMethod,
                        'notice_version' =>
                            config('clinic.privacy_notice_version'),
                    ],
                    $appointment,
                    $staffUserId
                );
            }

            /*
             * 8. Record initial appointment status history.
             */
            $this->statuses->history(
                $appointment,
                null,
                'pending',
                $staffUserId,
                'Appointment created.',
                null,
                $appointment->scheduled_at
            );

            /*
             * 9. Queue the initial notification after successful commit.
             *
             * Every new appointment starts as Pending.
             * A slot booking reserves capacity immediately.
             * A manual request has no reserved slot yet.
             */
            DB::afterCommit(function () use ($appointment) {
                $this->notifications->queue(
                    $appointment->fresh(),
                    'received'
                );
            });

            return $appointment->load([
                'patient',
                'service',
                'timeSlot',
                'consents',
            ]);
        }, 3);
    }
}
