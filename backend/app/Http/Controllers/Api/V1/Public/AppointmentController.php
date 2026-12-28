<?php

namespace App\Http\Controllers\Api\V1\Public;

use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Services\AppointmentBookingService;
use App\Services\PatientService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AppointmentController extends Controller
{
    public function __construct(
        private AppointmentBookingService $bookingService,
        private PatientService $patients,
    ) {}

    /**
     * Store a public guest appointment booking.
     */
    public function store(Request $request): JsonResponse
    {
        $data = $request->all();

        // Public bookings must always use the online channel.
        $data['booking_channel'] = 'online';

        try {
            $appointment = $this->bookingService->create($data);
        } catch (UniqueConstraintViolationException $e) {
            $token = $data['submission_token'] ?? null;

            // If no submission token was provided, this is not
            // necessarily a duplicate submission.
            if (! $token) {
                throw $e;
            }

            $appointment = Appointment::query()
                ->where('submission_token', $token)
                ->with([
                    'patient',
                    'service',
                    'timeSlot',
                ])
                ->first();

            // The unique constraint violation was not resolved
            // by an existing submission token.
            if (! $appointment) {
                throw $e;
            }
        }

        // Verify that the person reusing a submission token
        // has the same normalized phone number.
        if (! $appointment->wasRecentlyCreated) {
            $submittedPhone = $this->patients->normalizePhone(
                (string) $request->input('patient.phone')
            );

            $storedPhone = $this->patients->normalizePhone(
                (string) $appointment->patient_phone_snapshot
            );

            if (! hash_equals($storedPhone, $submittedPhone)) {
                return response()->json([
                    'success' => false,
                    'message' => 'This submission was already used.',
                ], 409);
            }
        }

        return response()->json([
            'success' => true,
            'message' => 'Your appointment request has been submitted successfully.',
            'data' => [
                'booking_reference' => $appointment->booking_reference,
                'booking_type' => $appointment->booking_type,
                'status' => $appointment->status,
                'scheduled_at' => $appointment->scheduled_at?->toIso8601String(),
                'preferred_date' => $appointment->preferred_date?->toDateString(),

                'service' => [
                    'slug' => $appointment->service->slug,
                    'name' => $appointment->locale === 'ne'
                        ? $appointment->service->name_ne
                        : $appointment->service->name_en,
                ],
            ],
        ], $appointment->wasRecentlyCreated ? 201 : 200);
    }
}
