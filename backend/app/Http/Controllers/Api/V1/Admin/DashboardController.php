<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\Patient;
use App\Models\Service;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        // Only active staff accounts can access the dashboard.
        abort_unless($request->user()->is_active, 403, 'Your account is inactive.');

        $now = CarbonImmutable::now(config('app.timezone'));

        $todayStart = $now->startOfDay();
        $tomorrowStart = $todayStart->addDay();

        // Today's appointments, excluding rejected and cancelled bookings.
        $todayAppointments = Appointment::query()
            ->where('scheduled_at', '>=', $todayStart)
            ->where('scheduled_at', '<', $tomorrowStart)
            ->whereNotIn('status', ['rejected', 'cancelled'])
            ->count();

        // All appointments awaiting staff confirmation.
        $pendingAppointments = Appointment::query()
            ->where('status', 'pending')
            ->count();

        // Exclude patient records merged into another patient.
        $totalPatients = Patient::query()
            ->whereNull('merged_into_patient_id')
            ->count();

        $totalServices = Service::query()
            ->where('is_active', true)
            ->count();

        // Five most recently created appointments.
        $recentAppointments = Appointment::query()
            ->with([
                'patient:id,full_name,patient_code',
                'service:id,name_en,name_ne',
            ])
            ->latest('created_at')
            ->limit(5)
            ->get()
            ->map(fn (Appointment $appointment) => [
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
            ]);

        // Five upcoming appointments awaiting confirmation or already confirmed.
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
            ->map(fn (Appointment $appointment) => [
                'id' => $appointment->id,
                'booking_reference' => $appointment->booking_reference,
                'patient_name' => $appointment->patient?->full_name,
                'service_name' => $appointment->locale === 'ne'
                    ? $appointment->service?->name_ne
                    : $appointment->service?->name_en,
                'status' => $appointment->status,
                'scheduled_at' => $appointment->scheduled_at?->toIso8601String(),
            ]);

        return response()->json([
            'success' => true,
            'data' => [
                'appointments' => [
                    'today' => $todayAppointments,
                    'pending' => $pendingAppointments,
                ],
                'patients' => [
                    'total' => $totalPatients,
                ],
                'services' => [
                    'active' => $totalServices,
                ],
                'recent_appointments' => $recentAppointments,
                'upcoming_appointments' => $upcomingAppointments,
            ],
        ]);
    }
}
