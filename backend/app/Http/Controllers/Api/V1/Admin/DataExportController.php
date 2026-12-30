<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\Patient;
use App\Models\Service;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DataExportController extends Controller
{
    /**
     * Export appointment records as CSV.
     */
    public function appointments(Request $request): StreamedResponse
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
        ]);

        $query = Appointment::query()
            ->with([
                'patient:id,patient_code,full_name,phone,email',
                'service:id,name_en,name_ne',
            ]);

        $this->applyAppointmentFilters($query, $validated);

        $filename = 'appointments_' . now()->format('Ymd_His') . '.csv';

        return response()->streamDownload(function () use ($query) {
            $handle = fopen('php://output', 'w');

            // UTF-8 BOM helps spreadsheet applications display Nepali text.
            fwrite($handle, "\xEF\xBB\xBF");

            $this->writeCsvRow($handle, [
                'Booking Reference',
                'Patient Code',
                'Patient Name',
                'Patient Phone',
                'Patient Email',
                'Service (English)',
                'Service (Nepali)',
                'Booking Type',
                'Booking Channel',
                'Status',
                'Scheduled At',
                'Preferred Date',
                'Created At',
            ]);

            $query->orderBy('id')->chunkById(500, function ($appointments) use ($handle) {
                foreach ($appointments as $appointment) {
                    $this->writeCsvRow($handle, [
                        $appointment->booking_reference,
                        $appointment->patient?->patient_code,
                        $appointment->patient_name_snapshot,
                        $appointment->patient_phone_snapshot,
                        $appointment->patient_email_snapshot,
                        $appointment->service?->name_en,
                        $appointment->service?->name_ne,
                        $appointment->booking_type,
                        $appointment->booking_channel,
                        $appointment->status,
                        $appointment->scheduled_at,
                        $appointment->preferred_date,
                        $appointment->created_at,
                    ]);
                }
            });

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'no-store, no-cache, must-revalidate',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * Export non-merged patient records as CSV.
     */
    public function patients(Request $request): StreamedResponse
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

        $filename = 'patients_' . now()->format('Ymd_His') . '.csv';

        return response()->streamDownload(function () use ($query) {
            $handle = fopen('php://output', 'w');

            fwrite($handle, "\xEF\xBB\xBF");

            $this->writeCsvRow($handle, [
                'Patient Code',
                'Full Name',
                'Phone',
                'Email',
                'Gender',
                'Date of Birth',
                'Address',
                'Registered At',
            ]);

            $query->orderBy('id')->chunkById(500, function ($patients) use ($handle) {
                foreach ($patients as $patient) {
                    $this->writeCsvRow($handle, [
                        $patient->patient_code,
                        $patient->full_name,
                        $patient->phone,
                        $patient->email,
                        $patient->gender,
                        $patient->date_of_birth,
                        $patient->address,
                        $patient->created_at,
                    ]);
                }
            });

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'no-store, no-cache, must-revalidate',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * Export an operational summary as CSV.
     *
     * Date filters apply to appointment statistics.
     * Patient and service totals are current totals.
     */
    public function reports(Request $request): StreamedResponse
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

        $this->applyAppointmentFilters(
            $appointmentQuery,
            $validated
        );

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

        $patientTotal = Patient::query()
            ->whereNull('merged_into_patient_id')
            ->count();

        $registeredToday = Patient::query()
            ->whereNull('merged_into_patient_id')
            ->whereDate('created_at', today())
            ->count();

        $serviceTotal = Service::count();

        $activeServiceTotal = Service::where('is_active', true)->count();

        $filename = 'operational_report_' . now()->format('Ymd_His') . '.csv';

        return response()->streamDownload(function () use (
            $validated,
            $totalAppointments,
            $statusBreakdown,
            $bookingTypeBreakdown,
            $bookingChannelBreakdown,
            $patientTotal,
            $registeredToday,
            $serviceTotal,
            $activeServiceTotal
        ) {
            $handle = fopen('php://output', 'w');

            fwrite($handle, "\xEF\xBB\xBF");

            $this->writeCsvRow($handle, [
                'Report Section',
                'Metric',
                'Value',
            ]);

            $this->writeCsvRow($handle, [
                'Filters',
                'Start Date',
                $validated['start_date'] ?? 'All dates',
            ]);

            $this->writeCsvRow($handle, [
                'Filters',
                'End Date',
                $validated['end_date'] ?? 'All dates',
            ]);

            $this->writeCsvRow($handle, [
                'Filters',
                'Service ID',
                $validated['service_id'] ?? 'All services',
            ]);

            $this->writeCsvRow($handle, [
                'Appointments',
                'Total',
                $totalAppointments,
            ]);

            foreach ($statusBreakdown as $status => $total) {
                $this->writeCsvRow($handle, [
                    'Appointments by Status',
                    $status,
                    $total,
                ]);
            }

            foreach ($bookingTypeBreakdown as $type => $total) {
                $this->writeCsvRow($handle, [
                    'Appointments by Booking Type',
                    $type,
                    $total,
                ]);
            }

            foreach ($bookingChannelBreakdown as $channel => $total) {
                $this->writeCsvRow($handle, [
                    'Appointments by Booking Channel',
                    $channel,
                    $total,
                ]);
            }

            $this->writeCsvRow($handle, [
                'Patients',
                'Total Non-Merged Patients',
                $patientTotal,
            ]);

            $this->writeCsvRow($handle, [
                'Patients',
                'Registered Today',
                $registeredToday,
            ]);

            $this->writeCsvRow($handle, [
                'Services',
                'Total Services',
                $serviceTotal,
            ]);

            $this->writeCsvRow($handle, [
                'Services',
                'Active Services',
                $activeServiceTotal,
            ]);

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'no-store, no-cache, must-revalidate',
            'X-Content-Type-Options' => 'nosniff',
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

    /**
     * Write a CSV row while protecting spreadsheet users
     * from CSV formula injection.
     */
    private function writeCsvRow($handle, array $values): void
    {
        $safeValues = array_map(function ($value) {
            if ($value === null) {
                return '';
            }

            $value = (string) $value;

            if (preg_match('/^[\s]*[=+\-@]/u', $value)) {
                return "'" . $value;
            }

            return $value;
        }, $values);

        fputcsv($handle, $safeValues, ',', '"', '');
    }
}
