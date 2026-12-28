<?php

namespace App\Services;

use App\Jobs\SendAppointmentNotification;
use App\Models\Appointment;
use App\Models\NotificationLog;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

class NotificationService
{
    /**
     * Supported automated notification types.
     */
    private const NOTIFICATION_TYPES = [
        'received',
        'confirmed',
        'rejected',
        'cancelled',
        'rescheduled',
    ];

    /**
     * Queue notifications after the appointment transaction commits.
     *
     * SMS is the primary automated channel.
     * Email is an additional optional channel.
     */
    public function queue(
        Appointment $appointment,
        string $notificationType
    ): void {
        if (! in_array($notificationType, self::NOTIFICATION_TYPES, true)) {
            throw ValidationException::withMessages([
                'notification_type' => 'Unsupported notification type.',
            ]);
        }

        $appointment->loadMissing([
            'patient',
            'service',
        ]);

        $patient = $appointment->patient;

        if (! $patient) {
            throw new \RuntimeException(
                'Cannot notify an appointment without a patient.'
            );
        }
        
        if (! $appointment->service) {
            throw new \RuntimeException(
                'Cannot notify an appointment without a service.'
            );
        }

        $message = $this->buildMessage(
            $appointment,
            $notificationType
        );

        $channels = [];

        // Primary automated notification channel.
        if (filled($patient->phone)) {
            $channels[] = [
                'channel' => 'sms',
                'recipient' => $patient->phone,
            ];
        }

        // Email is optional and supplementary.
        if (filled($patient->email)) {
            $channels[] = [
                'channel' => 'email',
                'recipient' => $patient->email,
            ];
        }

        // The booking transaction must commit before logs and jobs
        // are created. Notification failure must not undo a booking.
        DB::afterCommit(function () use (
            $appointment,
            $patient,
            $notificationType,
            $channels,
            $message
        ) {
            foreach ($channels as $channel) {
                $log = NotificationLog::create([
                    'appointment_id' => $appointment->id,
                    'patient_id' => $patient->id,
                    'notification_type' => $notificationType,
                    'channel' => $channel['channel'],
                    'recipient' => $channel['recipient'],
                    'status' => 'queued',
                    'attempted_at' => null,
                ]);

                try {
                    SendAppointmentNotification::dispatch(
                        $log->id,
                        $message
                    );
                } catch (Throwable $exception) {
                    // The notification could not even be dispatched.
                    // Keep the appointment intact and record the failure.
                    $log->update([
                        'status' => 'failed',
                        'failure_reason' => mb_substr(
                            $exception->getMessage(),
                            0,
                            5000
                        ),
                    ]);
                }
            }
        });
    }

    /**
     * Record a manual phone call made by reception.
     */
    public function recordPhoneCallOutcome(
        Appointment $appointment,
        int $staffUserId,
        string $outcome,
        ?string $notes = null
    ): NotificationLog {
        $allowedOutcomes = [
            'answered',
            'no_answer',
            'voicemail',
            'wrong_number',
            'call_back_requested',
        ];

        if (! in_array($outcome, $allowedOutcomes, true)) {
            throw ValidationException::withMessages([
                'call_outcome' => 'Invalid phone call outcome.',
            ]);
        }

        if ($notes !== null && mb_strlen($notes) > 2000) {
            throw ValidationException::withMessages([
                'notes' => 'Call notes cannot exceed 2000 characters.',
            ]);
        }

        return NotificationLog::create([
            'appointment_id' => $appointment->id,
            'patient_id' => $appointment->patient_id,
            'recorded_by_user_id' => $staffUserId,
            'notification_type' => 'appointment_update',
            'channel' => 'phone',
            'recipient' => $appointment->patient_phone_snapshot,
            'status' => 'attempted',
            'call_outcome' => $outcome,
            'notes' => $notes,
            'attempted_at' => now(),
        ]);
    }

    /**
     * Build the notification message in the patient's selected language.
     */
    private function buildMessage(
        Appointment $appointment,
        string $type
    ): string {
        $locale = $appointment->locale === 'ne' ? 'ne' : 'en';

        $reference = $appointment->booking_reference;

        $service = $locale === 'ne'
            ? ($appointment->service->name_ne ?? $appointment->service->name_en)
            : $appointment->service->name_en;

        $date = $appointment->scheduled_at
            ? $appointment->scheduled_at
                ->timezone(config('app.timezone'))
                ->format('d M Y, h:i A')
            : (
                $appointment->preferred_date
                    ? $appointment->preferred_date->format('d M Y')
                    : null
            );

        if ($locale === 'ne') {
            $messages = [
                'received' =>
                    "अकबर मेडिकल सेन्टरमा तपाईंको अपोइन्टमेन्ट अनुरोध {$reference} प्राप्त भएको छ। हाम्रो रिसेप्सन टोलीले समीक्षा गरी तपाईंलाई सम्पर्क गर्नेछ।",

                'confirmed' =>
                    "तपाईंको अपोइन्टमेन्ट {$reference} पुष्टि भएको छ। सेवा: {$service}। मिति/समय: {$date}।",

                'rejected' =>
                    "तपाईंको अपोइन्टमेन्ट अनुरोध {$reference} पुष्टि गर्न सकिएन। कृपया रिसेप्सनमा सम्पर्क गर्नुहोस्।",

                'cancelled' =>
                    "तपाईंको अपोइन्टमेन्ट {$reference} रद्द गरिएको छ। थप जानकारीका लागि रिसेप्सनमा सम्पर्क गर्नुहोस्।",

                'rescheduled' =>
                    "तपाईंको अपोइन्टमेन्ट {$reference} को मिति/समय परिवर्तन गरिएको छ। नयाँ मिति/समय: {$date}।",
            ];
        } else {
            $messages = [
                'received' =>
                    "Your Akbar Medical Center appointment request {$reference} has been received. Our reception team will review it and contact you.",

                'confirmed' =>
                    "Your Akbar Medical Center appointment {$reference} for {$service} is confirmed. Date/time: {$date}.",

                'rejected' =>
                    "Your Akbar Medical Center appointment request {$reference} could not be confirmed. Please contact reception.",

                'cancelled' =>
                    "Your Akbar Medical Center appointment {$reference} has been cancelled. Please contact reception if you need assistance.",

                'rescheduled' =>
                    "Your Akbar Medical Center appointment {$reference} has been rescheduled. New date/time: {$date}.",
            ];
        }

        return $messages[$type];
    }
}
