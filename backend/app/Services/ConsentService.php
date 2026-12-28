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
     *
     * Online users cannot record a declined consent through
     * this method. An unchecked online checkbox must fail
     * validation before patient or appointment creation.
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
            'notes' => ['nullable', 'string'],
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
     * Record optional marketing consent only when the
     * patient was asked and provided an answer.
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
            'was_asked' => ['required', 'boolean'],
            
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
            'notes' => ['nullable', 'string'],
        ])->validate();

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
        
        if (($method === 'online') !== ($recordedByUserId === null)) {
            throw ValidationException::withMessages([
                'consent_method' => 'Staff are required for in-person and phone consent only.',
            ]);
        }

        if ($appointment && $appointment->patient_id !== $patient->id) {
            throw ValidationException::withMessages([
                'appointment_id' => 'This appointment belongs to another patient.',
            ]);
        }

        $noticeVersion = config('clinic.privacy_notice_version');

        return PatientConsent::create([
            'patient_id' => $patient->id,
            'appointment_id' => $appointment?->id,
            'consent_type' => $consentType,
            'consent_method' => $method,
            'notice_version' => $noticeVersion,
            'consent_status' => $status,
            'consented_at' => $status === 'accepted'
                ? now()
                : null,
            'recorded_by_user_id' => $recordedByUserId,
            'notes' => $notes,
        ]);
    }
}
