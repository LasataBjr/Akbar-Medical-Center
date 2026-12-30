<?php

namespace App\Services;

use App\Models\Appointment;
use App\Models\Patient;
use App\Models\PatientConsent;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class ConsentService
{
    public const APPOINTMENT_CONSENT = 'appointment_processing';

    public const MARKETING_CONSENT = 'marketing';

    /**
     * Record required appointment-processing consent.
     */
    public function recordAppointmentConsent(
        Patient $patient,
        array $data,
        ?Appointment $appointment = null,
        ?int $recordedByUserId = null
    ): PatientConsent {
        $validated = Validator::make($data, [
            'consent_method' => [
                'required',
                'in:online,in_person,phone',
            ],
            'consent_status' => [
                'required',
                'in:accepted,declined',
            ],
            'notice_version' => [
                'required',
                'string',
                'max:30',
            ],
            'notes' => [
                'nullable',
                'string',
            ],
        ])->validate();

        if (
            $validated['consent_method'] === 'online'
            && $validated['consent_status'] !== 'accepted'
        ) {
            throw ValidationException::withMessages([
                'consent_status' => [
                    'Appointment-processing consent must be accepted to continue online.',
                ],
            ]);
        }

        return $this->createConsent(
            patient: $patient,
            appointment: $appointment,
            consentType: self::APPOINTMENT_CONSENT,
            method: $validated['consent_method'],
            noticeVersion: $validated['notice_version'],
            status: $validated['consent_status'],
            recordedByUserId: $recordedByUserId,
            notes: $validated['notes'] ?? null,
        );
    }

    /**
     * Record marketing consent only when the patient
     * was asked and provided an answer.
     *
     * Returns null when the patient was not asked.
     */
    public function recordMarketingConsent(
        Patient $patient,
        array $data,
        ?Appointment $appointment = null,
        ?int $recordedByUserId = null
    ): ?PatientConsent {
        $validated = Validator::make($data, [
            'was_asked' => [
                'required',
                'boolean',
            ],

            'consent_method' => [
                'required_if:was_asked,true',
                'nullable',
                'in:online,in_person,phone',
            ],

            'notice_version' => [
                'required_if:was_asked,true',
                'nullable',
                'string',
                'max:30',
            ],

            'answer' => [
                'required_if:was_asked,true',
                'nullable',
                'in:accepted,declined',
            ],

            'notes' => [
                'nullable',
                'string',
            ],
        ])->validate();

        /*
         * If the patient was not asked, no marketing
         * consent record should be created.
         */
        if (!$validated['was_asked']) {
            if (filled($validated['answer'] ?? null)) {
                throw ValidationException::withMessages([
                    'answer' => [
                        'A marketing consent answer cannot be recorded when the patient was not asked.',
                    ],
                ]);
            }

            return null;
        }

        if (blank($validated['answer'] ?? null)) {
            throw ValidationException::withMessages([
                'answer' => [
                    'A marketing consent answer is required because the patient was asked.',
                ],
            ]);
        }

        return $this->createConsent(
            patient: $patient,
            appointment: $appointment,
            consentType: self::MARKETING_CONSENT,
            method: $validated['consent_method'],
            noticeVersion: $validated['notice_version'],
            status: $validated['answer'],
            recordedByUserId: $recordedByUserId,
            notes: $validated['notes'] ?? null,
        );
    }

    /**
     * Centralized consent record creation.
     */
    private function createConsent(
        Patient $patient,
        ?Appointment $appointment,
        string $consentType,
        string $method,
        string $noticeVersion,
        string $status,
        ?int $recordedByUserId,
        ?string $notes
    ): PatientConsent {

        /*
         * Online consent must not be attributed to a staff member.
         * In-person and phone consent must have a staff member.
         */
        if (
            ($method === 'online' && $recordedByUserId !== null)
            || ($method !== 'online' && $recordedByUserId === null)
        ) {
            throw ValidationException::withMessages([
                'consent_method' => [
                    'A staff account is required for in-person and phone consent. Online consent must not have a staff recorder.',
                ],
            ]);
        }

        /*
         * Verify that the appointment belongs to this patient.
         */
        if (
            $appointment
            && (int) $appointment->patient_id !== (int) $patient->id
        ) {
            throw ValidationException::withMessages([
                'appointment_id' => [
                    'This appointment belongs to another patient.',
                ],
            ]);
        }

        /*
         * Use the active server-side privacy notice version.
         * Reject a stale or mismatched version.
         */
        $currentNoticeVersion = (string) config(
            'clinic.privacy_notice_version'
        );

        if (
            $currentNoticeVersion === ''
            || $noticeVersion !== $currentNoticeVersion
        ) {
            throw ValidationException::withMessages([
                'notice_version' => [
                    'The privacy notice version is outdated. Please refresh and try again.',
                ],
            ]);
        }

        /*
         * Record the time of the patient's response,
         * whether accepted or declined.
         */
        return PatientConsent::create([
            'patient_id' => $patient->id,
            'appointment_id' => $appointment?->id,
            'consent_type' => $consentType,
            'consent_method' => $method,
            'notice_version' => $currentNoticeVersion,
            'consent_status' => $status,
            'consented_at' => now(),
            'recorded_by_user_id' => $recordedByUserId,
            'notes' => $notes,
        ]);
    }
}
