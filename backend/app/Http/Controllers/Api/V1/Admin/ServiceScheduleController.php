<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Service;
use App\Models\ServiceSchedule;
use App\Services\SlotGenerationService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ServiceScheduleController extends Controller
{
    public function __construct(
        private readonly SlotGenerationService $slotGenerationService
    ) {
    }

    /**
     * List service schedules.
     */
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'service_id' => [
                'nullable',
                'integer',
                'exists:services,id',
            ],
            'day_of_week' => [
                'nullable',
                'integer',
                'between:0,6',
            ],
            'is_active' => ['nullable', 'boolean'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $schedules = ServiceSchedule::query()
            ->with('service:id,name_en,name_ne')
            ->when(
                isset($validated['service_id']),
                fn ($query) => $query->where(
                    'service_id',
                    $validated['service_id']
                )
            )
            ->when(
                isset($validated['day_of_week']),
                fn ($query) => $query->where(
                    'day_of_week',
                    $validated['day_of_week']
                )
            )
            ->when(
                array_key_exists('is_active', $validated),
                fn ($query) => $query->where(
                    'is_active',
                    $validated['is_active']
                )
            )
            ->orderBy('service_id')
            ->orderBy('day_of_week')
            ->orderBy('start_time')
            ->paginate($validated['per_page'] ?? 15);

        return response()->json([
            'success' => true,
            'data' => $schedules,
        ]);
    }


    /**
     * Create a weekly service schedule.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $this->validateSchedule($request);

        $this->ensureNoOverlap($validated);

        $schedule = DB::transaction(function () use ($validated) {
            $schedule = ServiceSchedule::create([
                ...$validated,
                'is_active' => $validated['is_active'] ?? true,
            ]);

            $this->recordAudit(
                'created',
                $schedule,
                null,
                $schedule->only([
                    'service_id',
                    'day_of_week',
                    'start_time',
                    'end_time',
                    'slot_duration_minutes',
                    'capacity_per_slot',
                    'effective_from',
                    'effective_until',
                    'is_active',
                ])
            );

            return $schedule;
        });

        $generation = null;

        if ($schedule->is_active) {
            $generation = $this->generateForService($schedule->service_id);
        }

        return response()->json([
            'success' => true,
            'message' => 'Service schedule created successfully.',
            'data' => $schedule->load('service'),
            'slot_generation' => $generation,
        ], 201);
    }


    /**
     * Display one schedule.
     */
    public function show(int $id): JsonResponse
    {
        $schedule = ServiceSchedule::query()
            ->with([
                'service:id,name_en,name_ne',
            ])
            ->withCount('timeSlots')
            ->findOrFail($id);

        return response()->json([
            'success' => true,
            'data' => $schedule,
        ]);
    }


    /**
     * Update a weekly schedule.
     */
    public function update(Request $request, int $id): JsonResponse
    {
        $schedule = ServiceSchedule::findOrFail($id);

        $validated = $this->validateSchedule($request, true);

        $merged = array_merge(
            $schedule->only([
                'service_id',
                'day_of_week',
                'start_time',
                'end_time',
                'slot_duration_minutes',
                'capacity_per_slot',
                'effective_from',
                'effective_until',
                'is_active',
            ]),
            $validated
        );

        $merged['effective_from'] = $validated['effective_from']
            ?? $schedule->effective_from->toDateString();

        $merged['effective_until'] = array_key_exists(
            'effective_until',
            $validated
        )
            ? $validated['effective_until']
            : $schedule->effective_until?->toDateString();

        $this->ensureNoOverlap($merged, $schedule->id);

        $updatedSchedule = DB::transaction(function () use (
            $schedule,
            $validated
        ) {
            $lockedSchedule = ServiceSchedule::query()
                ->lockForUpdate()
                ->findOrFail($schedule->id);

            $oldValues = $lockedSchedule->only(array_keys($validated));

            $lockedSchedule->update($validated);

            $this->recordAudit(
                'updated',
                $lockedSchedule,
                $oldValues,
                $lockedSchedule->only(array_keys($validated))
            );

            return $lockedSchedule;
        });

        $generation = $this->generateForService(
            $updatedSchedule->service_id
        );

        return response()->json([
            'success' => true,
            'message' => 'Service schedule updated successfully.',
            'data' => $updatedSchedule->fresh('service'),
            'slot_generation' => $generation,
        ]);
    }


    /**
     * Deactivate a schedule instead of deleting it.
     *
     * Existing time slots and appointments are preserved.
     */
    public function destroy(int $id): JsonResponse
    {
        $schedule = DB::transaction(function () use ($id) {
            $schedule = ServiceSchedule::query()
                ->lockForUpdate()
                ->findOrFail($id);

            if (! $schedule->is_active) {
                return $schedule;
            }

            $oldValues = ['is_active' => $schedule->is_active];

            $schedule->update([
                'is_active' => false,
            ]);

            $this->recordAudit(
                'deactivated',
                $schedule,
                $oldValues,
                ['is_active' => false]
            );

            return $schedule;
        });

        $generation = $this->generateForService($schedule->service_id);

        return response()->json([
            'success' => true,
            'message' => 'Schedule deactivated. Existing appointments have not been cancelled.',
            'data' => $schedule->fresh('service'),
            'slot_generation' => $generation,
        ]);
    }


    /**
     * Manually generate or reconcile time slots.
     */
    public function generateSlots(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'service_id' => [
                'nullable',
                'integer',
                'exists:services,id',
            ],

            'from_date' => [
                'nullable',
                'date_format:Y-m-d',
            ],

            'until_date' => [
                'nullable',
                'date_format:Y-m-d',
                'after_or_equal:from_date',
            ],
        ]);

        $serviceId = $validated['service_id'] ?? null;

        $fromDate = $validated['from_date'] ?? null;

        $untilDate = $validated['until_date'] ?? null;

        try {
            $report = $this->slotGenerationService->generate(
                $serviceId,
                $fromDate,
                $untilDate
            );
        } catch (\InvalidArgumentException $exception) {
            throw ValidationException::withMessages([
                'date_range' => [$exception->getMessage()],
            ]);
        }

        return response()->json([
            'success' => empty($report['errors'])
                && empty($report['capacity_conflicts']),

            'message' => 'Slot generation process completed.',
            'data' => $report,
        ], empty($report['errors']) ? 200 : 422);
    }


    /**
     * Validate schedule input.
     */
    private function validateSchedule(
        Request $request,
        bool $updating = false
    ): array {
        $required = $updating ? 'sometimes|required' : 'required';

        return $request->validate([
            'service_id' => [
                $required,
                'integer',
                'exists:services,id',
            ],

            'day_of_week' => [
                $required,
                'integer',
                'between:0,6',
            ],

            'start_time' => [
                $required,
                'date_format:H:i',
            ],

            'end_time' => [
                $required,
                'date_format:H:i',
                'after:start_time',
            ],

            'slot_duration_minutes' => [
                $required,
                'integer',
                'min:1',
                'max:1440',
            ],

            'capacity_per_slot' => [
                $required,
                'integer',
                'min:1',
                'max:1000',
            ],

            'effective_from' => [
                $required,
                'date_format:Y-m-d',
            ],

            'effective_until' => [
                'sometimes',
                'nullable',
                'date_format:Y-m-d',
                'after_or_equal:effective_from',
            ],

            'is_active' => [
                'sometimes',
                'boolean',
            ],
        ]);
    }


    /**
     * Prevent overlapping active schedules for the same
     * service and weekday when their effective date ranges overlap.
     */
    private function ensureNoOverlap(
        array $data,
        ?int $ignoreId = null
    ): void {
        if (! ($data['is_active'] ?? true)) {
            return;
        }

        $query = ServiceSchedule::query()
            ->where('service_id', $data['service_id'])
            ->where('day_of_week', $data['day_of_week'])
            ->where('is_active', true)
            ->where('start_time', '<', $data['end_time'])
            ->where('end_time', '>', $data['start_time'])
            ->whereDate(
                'effective_from',
                '<=',
                $data['effective_until'] ?? '9999-12-31'
            )
            ->where(function ($query) use ($data) {
                $query->whereNull('effective_until')
                    ->orWhereDate(
                        'effective_until',
                        '>=',
                        $data['effective_from']
                    );
            });

        if ($ignoreId !== null) {
            $query->where('id', '!=', $ignoreId);
        }

        if ($query->exists()) {
            throw ValidationException::withMessages([
                'schedule' => [
                    'This schedule overlaps an existing active schedule for the same service and weekday.',
                ],
            ]);
        }
    }


    /**
     * Generate slots for a service using the configured
     * rolling generation window.
     */
    private function generateForService(int $serviceId): array
    {
        return $this->slotGenerationService->generate($serviceId);
    }


    /**
     * Write an audit log.
     */
    private function recordAudit(
        string $action,
        ServiceSchedule $schedule,
        ?array $oldValues,
        ?array $newValues
    ): void {
        AuditLog::create([
            'user_id' => request()->user()?->id,
            'action' => $action,
            'module' => 'service_schedules',
            'record_type' => ServiceSchedule::class,
            'record_id' => $schedule->id,
            'old_values' => $oldValues,
            'new_values' => $newValues,
            'ip_address' => request()->ip(),
            'user_agent' => request()->userAgent(),
        ]);
    }
}
