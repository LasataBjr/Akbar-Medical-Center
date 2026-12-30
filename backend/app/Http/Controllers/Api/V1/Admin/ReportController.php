<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\Patient;
use App\Models\Service;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ReportController extends Controller
{
    /**
     * Appointment report.
     *
     * Includes slot bookings and manual requests.
     */
    public function appointments(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'start_date' => ['sometimes', 'required', 'date'],
            'end_date' => [
                'sometimes',
                'required',
                'date',
                'after_or_equal:start_date',
            ],
            'service_id' => ['sometimes', 'integer', 'exists:services,id'],
            'status' => [
                'sometimes',
                'string',
                'in:pending,confirmed,rejected,checked_in,completed,cancelled,no_show',
            ],
            'booking_type' => [
                'sometimes',
                'string',
                'in:slot,manual_request',
            ],
            'booking_channel' => [
                'sometimes',
                'string',
                'in:online,walk_in,phone',
            ],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $query = Appointment::with([
            'patient:id,patient_code,full_name,phone',
            'service:id,name_en,name_ne',
            'timeSlot:id,start_at,end_at',
        ]);

        $this->applyAppointmentFilters($query, $validated);

        $appointments = $query
            ->orderByDesc('created_at')
            ->paginate($validated['per_page'] ?? 15)
            ->withQueryString();

        return response()->json([
            'success' => true,
            'filters' => [
                'start_date' => $validated['start_date'] ?? null,
                'end_date' => $validated['end_date'] ?? null,
                'service_id' => $validated['service_id'] ?? null,
                'status' => $validated['status'] ?? null,
                'booking_type' => $validated['booking_type'] ?? null,
                'booking_channel' => $validated['booking_channel'] ?? null,
            ],
            'data' => $appointments,
        ]);
    }

    /**
     * Patient report.
     *
     * Merged patient records are excluded.
     */
    public function patients(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'start_date' => ['sometimes', 'required', 'date'],
            'end_date' => [
                'sometimes',
                'required',
                'date',
                'after_or_equal:start_date',
            ],
            'search' => ['sometimes', 'string', 'max:255'],
            'gender' => ['sometimes', 'nullable', 'string', 'max:30'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $query = Patient::query()
            ->whereNull('merged_into_patient_id');

        if (!empty($validated['start_date'])) {
            $query->whereDate(
                'created_at',
                '>=',
                $validated['start_date']
            );
        }

        if (!empty($validated['end_date'])) {
            $query->whereDate(
                'created_at',
                '<=',
                $validated['end_date']
            );
        }

        if (!empty($validated['search'])) {
            $search = $validated['search'];

            $query->where(function ($q) use ($search) {
                $q->where('patient_code', 'like', "%{$search}%")
                    ->orWhere('full_name', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%");
            });
        }

        if (!empty($validated['gender'])) {
            $query->where('gender', $validated['gender']);
        }

        $patients = $query
            ->select([
                'id',
                'patient_code',
                'full_name',
                'phone',
                'email',
                'gender',
                'date_of_birth',
                'created_at',
            ])
            ->orderByDesc('created_at')
            ->paginate($validated['per_page'] ?? 15)
            ->withQueryString();

        return response()->json([
            'success' => true,
            'filters' => [
                'start_date' => $validated['start_date'] ?? null,
                'end_date' => $validated['end_date'] ?? null,
                'search' => $validated['search'] ?? null,
                'gender' => $validated['gender'] ?? null,
            ],
            'data' => $patients,
        ]);
    }

    /**
     * Overall operational summary.
     *
     * Date filters apply to appointment statistics.
     * Patient and service totals are current totals.
     */
    public function summary(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'start_date' => ['sometimes', 'required', 'date'],
            'end_date' => [
                'sometimes',
                'required',
                'date',
                'after_or_equal:start_date',
            ],
            'service_id' => ['sometimes', 'integer', 'exists:services,id'],
        ]);

        $appointmentQuery = Appointment::query();

        $this->applyAppointmentFilters($appointmentQuery, $validated);

        $totalAppointments = (clone $appointmentQuery)->count();

        $statusBreakdown = (clone $appointmentQuery)
            ->select('status', DB::raw('COUNT(*) as total'))
            ->groupBy('status')
            ->pluck('total', 'status');

        $bookingTypeBreakdown = (clone $appointmentQuery)
            ->select('booking_type', DB::raw('COUNT(*) as total'))
            ->groupBy('booking_type')
            ->pluck('total', 'booking_type');

        $bookingChannelBreakdown = (clone $appointmentQuery)
            ->select('booking_channel', DB::raw('COUNT(*) as total'))
            ->groupBy('booking_channel')
            ->pluck('total', 'booking_channel');

        $patientTotals = Patient::query()
            ->whereNull('merged_into_patient_id')
            ->selectRaw('COUNT(*) as total')
            ->selectRaw(
                'SUM(CASE WHEN DATE(created_at) = ? THEN 1 ELSE 0 END) as registered_today',
                [today()->toDateString()]
            )
            ->first();

        $serviceTotals = Service::query()
            ->selectRaw('COUNT(*) as total')
            ->selectRaw(
                'SUM(CASE WHEN is_active = 1 THEN 1 ELSE 0 END) as active'
            )
            ->first();

        return response()->json([
            'success' => true,
            'filters' => [
                'start_date' => $validated['start_date'] ?? null,
                'end_date' => $validated['end_date'] ?? null,
                'service_id' => $validated['service_id'] ?? null,
            ],
            'data' => [
                'appointments' => [
                    'total' => $totalAppointments,
                    'by_status' => $statusBreakdown,
                    'by_booking_type' => $bookingTypeBreakdown,
                    'by_booking_channel' => $bookingChannelBreakdown,
                ],
                'patients' => [
                    'total' => (int) $patientTotals->total,
                    'registered_today' => (int) $patientTotals->registered_today,
                ],
                'services' => [
                    'total' => (int) $serviceTotals->total,
                    'active' => (int) $serviceTotals->active,
                ],
            ],
        ]);
    }

    /**
     * Apply common appointment report filters.
     *
     * Uses scheduled_at for assigned appointments and
     * preferred_date for manual requests without a slot.
     */
    private function applyAppointmentFilters(
        Builder $query,
        array $filters
    ): void {
        if (
            !empty($filters['start_date']) ||
            !empty($filters['end_date'])
        ) {
            $query->where(function (Builder $dateQuery) use ($filters) {
                if (!empty($filters['start_date'])) {
                    $dateQuery->whereRaw(
                        'DATE(COALESCE(scheduled_at, preferred_date)) >= ?',
                        [$filters['start_date']]
                    );
                }

                if (!empty($filters['end_date'])) {
                    $dateQuery->whereRaw(
                        'DATE(COALESCE(scheduled_at, preferred_date)) <= ?',
                        [$filters['end_date']]
                    );
                }
            });
        }

        if (!empty($filters['service_id'])) {
            $query->where('service_id', $filters['service_id']);
        }

        if (!empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        if (!empty($filters['booking_type'])) {
            $query->where('booking_type', $filters['booking_type']);
        }

        if (!empty($filters['booking_channel'])) {
            $query->where('booking_channel', $filters['booking_channel']);
        }
    }
}
