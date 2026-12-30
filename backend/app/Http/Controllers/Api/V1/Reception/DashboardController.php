<?php

namespace App\Http\Controllers\Api\V1\Reception;

use App\Http\Controllers\Controller;
use App\Models\Appointment;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        // Only active staff accounts can access the dashboard.
        abort_unless(
            $request->user()->is_active,
            403,
            'Your account is inactive.'
        );

        $now = CarbonImmutable::now(config('app.timezone'));

        $todayStart = $now->startOfDay();
        $tomorrowStart = $todayStart->addDay();

        // Base query for appointments scheduled today.
        $todayQuery = Appointment::query()
            ->where('scheduled_at', '>=', $todayStart)
            ->where('scheduled_at', '<', $tomorrowStart);

        // Total appointments scheduled today, excluding rejected
        // and cancelled appointments.
        $todayAppointments = (clone $todayQuery)
            ->whereNotIn('status', ['rejected', 'cancelled'])
            ->count();

        // All appointments awaiting staff confirmation.
        $pendingAppointments = Appointment::query()
            ->where('status', 'pending')
            ->count();

        // Confirmed appointments scheduled today.
        $confirmedAppointments = (clone $todayQuery)
            ->where('status', 'confirmed')
            ->count();

        // Patients who have checked in today.
        $checkedInAppointments = (clone $todayQuery)
            ->where('status', 'checked_in')
            ->count();

        // Pending manual requests that do not have an assigned slot.
        $pendingManualRequests = Appointment::query()
            ->where('booking_type', 'manual_request')
            ->where('status', 'pending')
            ->whereNull('time_slot_id')
            ->count();

        // Today's scheduled appointment list.
        $todaysAppointmentList = Appointment::query()
            ->with([
                'patient:id,full_name,patient_code',
                'service:id,name_en,name_ne',
            ])
            ->where('scheduled_at', '>=', $todayStart)
            ->where('scheduled_at', '<', $tomorrowStart)
            ->whereNotIn('status', ['rejected', 'cancelled'])
            ->orderBy('scheduled_at')
            ->limit(10)
            ->get()
            ->map(fn (Appointment $appointment) =>
                $this->formatAppointment($appointment)
            );

        // Five upcoming appointments.
        $upcomingAppointments = Appointment::query()
            ->with([
                'patient:id,full_name,patient_code',
                'service:id,name_en,name_ne',
            ])
            ->whereIn('status', ['pending', 'confirmed'])
            ->where('scheduled_at', '>', $now)
            ->orderBy('scheduled_at')
            ->limit(5)
            ->get()
            ->map(fn (Appointment $appointment) =>
                $this->formatAppointment($appointment)
            );

        return response()->json([
            'success' => true,
            'data' => [
                'appointments' => [
                    'today' => $todayAppointments,
                    'pending' => $pendingAppointments,
                    'confirmed_today' => $confirmedAppointments,
                    'checked_in_today' => $checkedInAppointments,
                    'pending_manual_requests' => $pendingManualRequests,
                ],

                'todays_appointments' => $todaysAppointmentList,

                'upcoming_appointments' => $upcomingAppointments,
            ],
        ]);
    }

    /**
     * Format appointment information for dashboard responses.
     */
    private function formatAppointment(Appointment $appointment): array
    {
        return [
            'id' => $appointment->id,
            'booking_reference' => $appointment->booking_reference,

            'patient_name' => $appointment->patient?->full_name,

            'service_name' => $appointment->locale === 'ne'
                ? $appointment->service?->name_ne
                : $appointment->service?->name_en,

            'status' => $appointment->status,

            'scheduled_at' => $appointment->scheduled_at?->toIso8601String(),

            'preferred_date' => $appointment->preferred_date?->toDateString(),

            'booking_type' => $appointment->booking_type,
            'booking_channel' => $appointment->booking_channel,
        ];
    }
}
