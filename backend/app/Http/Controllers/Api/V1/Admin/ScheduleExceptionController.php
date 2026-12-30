<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\ScheduleException;
use App\Services\SlotGenerationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ScheduleExceptionController extends Controller
{
    public function __construct(
        private readonly SlotGenerationService $slotGenerationService
    ) {}

    /**
     * List schedule exceptions.
     */
    public function index(Request $request): JsonResponse
    {
        $query = ScheduleException::with(['service', 'createdBy']);

        if ($request->filled('service_id')) {
            $serviceId = $request->integer('service_id');

            $query->where(function ($q) use ($serviceId) {
                $q->where('service_id', $serviceId)
                    ->orWhereNull('service_id');
            });
        }

        if ($request->filled('exception_date')) {
            $query->whereDate(
                'exception_date',
                $request->input('exception_date')
            );
        }

        if ($request->filled('exception_type')) {
            $query->where(
                'exception_type',
                $request->input('exception_type')
            );
        }

        $exceptions = $query
            ->orderBy('exception_date')
            ->orderBy('service_id')
            ->paginate($request->integer('per_page', 15));

        return response()->json([
            'success' => true,
            'data' => $exceptions,
        ]);
    }

    /**
     * Create a schedule exception.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $this->validateException($request);

        $this->ensureNoConflict($validated);

        $exception = DB::transaction(function () use ($validated, $request) {
            $exception = ScheduleException::create([
                ...$validated,
                'created_by_user_id' => $request->user()->id,
            ]);

            $this->recordAudit(
                $request,
                'created',
                $exception,
                null,
                $exception->only([
                    'service_id',
                    'exception_date',
                    'exception_type',
                    'closed_from',
                    'closed_until',
                    'replacement_start_time',
                    'replacement_end_time',
                    'reason',
                ])
            );

            return $exception;
        });

        $report = $this->regenerateForException($exception);

        return response()->json([
            'success' => true,
            'message' => 'Schedule exception created successfully.',
            'data' => $exception->load(['service', 'createdBy']),
            'slot_generation' => $report,
        ], 201);
    }

    /**
     * Show one schedule exception.
     */
    public function show(int $id): JsonResponse
    {
        $exception = ScheduleException::with([
            'service',
            'createdBy',
        ])->findOrFail($id);

        return response()->json([
            'success' => true,
            'data' => $exception,
        ]);
    }

    /**
     * Update a schedule exception.
     */
    public function update(Request $request, int $id): JsonResponse
    {
        $exception = ScheduleException::findOrFail($id);

        // PUT request: all exception fields must be supplied.
        $validated = $this->validateException($request);

        $this->ensureNoConflict($validated, $exception->id);

        $oldValues = $exception->only([
            'service_id',
            'exception_date',
            'exception_type',
            'closed_from',
            'closed_until',
            'replacement_start_time',
            'replacement_end_time',
            'reason',
        ]);

        $updatedException = DB::transaction(function () use (
            $exception,
            $validated,
            $request,
            $oldValues
        ) {
            $exception->update($validated);

            $this->recordAudit(
                $request,
                'updated',
                $exception,
                $oldValues,
                $exception->only([
                    'service_id',
                    'exception_date',
                    'exception_type',
                    'closed_from',
                    'closed_until',
                    'replacement_start_time',
                    'replacement_end_time',
                    'reason',
                ])
            );

            return $exception;
        });

        // Reconcile both the old and new date/service scopes.
        $reports = $this->regenerateForScopes([
            [
                'service_id' => $oldValues['service_id'],
                'date' => $oldValues['exception_date'],
            ],
            [
                'service_id' => $updatedException->service_id,
                'date' => $updatedException->exception_date,
            ],
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Schedule exception updated successfully.',
            'data' => $updatedException->load(['service', 'createdBy']),
            'slot_generation' => $reports,
        ]);
    }

    /**
     * Delete a schedule exception.
     *
     * Deleting the exception removes the special schedule rule.
     * Slot generation then reconciles the date with the normal schedule.
     */
    public function destroy(Request $request, int $id): JsonResponse
    {
        $exception = ScheduleException::findOrFail($id);

        $scope = [
            'service_id' => $exception->service_id,
            'date' => $exception->exception_date,
        ];

        $oldValues = $exception->only([
            'service_id',
            'exception_date',
            'exception_type',
            'closed_from',
            'closed_until',
            'replacement_start_time',
            'replacement_end_time',
            'reason',
        ]);

        DB::transaction(function () use (
            $exception,
            $request,
            $oldValues
        ) {
            $this->recordAudit(
                $request,
                'deleted',
                $exception,
                $oldValues,
                null
            );

            $exception->delete();
        });

        $reports = $this->regenerateForScopes([$scope]);

        return response()->json([
            'success' => true,
            'message' => 'Schedule exception deleted successfully.',
            'slot_generation' => $reports,
        ]);
    }

    /**
     * Validate exception fields according to the selected exception type.
     */
    private function validateException(Request $request): array
    {
        $validated = $request->validate([
            'service_id' => [
                'nullable',
                'integer',
                'exists:services,id',
            ],
            'exception_date' => [
                'required',
                'date',
            ],
            'exception_type' => [
                'required',
                Rule::in([
                    'closed_all_day',
                    'partial_closure',
                    'modified_hours',
                ]),
            ],
            'closed_from' => [
                'nullable',
                'date_format:H:i',
                'required_if:exception_type,partial_closure',
            ],
            'closed_until' => [
                'nullable',
                'date_format:H:i',
                'required_if:exception_type,partial_closure',
                'after:closed_from',
            ],
            'replacement_start_time' => [
                'nullable',
                'date_format:H:i',
                'required_if:exception_type,modified_hours',
            ],
            'replacement_end_time' => [
                'nullable',
                'date_format:H:i',
                'required_if:exception_type,modified_hours',
                'after:replacement_start_time',
            ],
            'reason' => [
                'nullable',
                'string',
                'max:1000',
            ],
        ]);

        // Clear fields that do not belong to the selected exception type.
        if ($validated['exception_type'] !== 'partial_closure') {
            $validated['closed_from'] = null;
            $validated['closed_until'] = null;
        }

        if ($validated['exception_type'] !== 'modified_hours') {
            $validated['replacement_start_time'] = null;
            $validated['replacement_end_time'] = null;
        }

        return $validated;
    }

    /**
     * Prevent conflicting exceptions for the same date and scope.
     *
     * Multiple partial closures are allowed if their time ranges
     * do not overlap. A full-day closure or modified-hours rule
     * must be the only exception for that scope and date.
     */
    private function ensureNoConflict(
        array $data,
        ?int $ignoreId = null
    ): void {
        $query = ScheduleException::query()
            ->whereDate('exception_date', $data['exception_date']);

        if ($data['service_id'] === null) {
            $query->whereNull('service_id');
        } else {
            $query->where('service_id', $data['service_id']);
        }

        if ($ignoreId !== null) {
            $query->where('id', '!=', $ignoreId);
        }

        $existing = $query->get();

        if ($existing->isEmpty()) {
            return;
        }

        if ($data['exception_type'] !== 'partial_closure') {
            throw ValidationException::withMessages([
                'exception_date' => [
                    'An exception already exists for this service and date. Update the existing exception instead.',
                ],
            ]);
        }

        foreach ($existing as $item) {
            if ($item->exception_type !== 'partial_closure') {
                throw ValidationException::withMessages([
                    'exception_date' => [
                        'A full-day closure or modified-hours exception already exists for this service and date.',
                    ],
                ]);
            }

            $newStart = $data['closed_from'];
            $newEnd = $data['closed_until'];

            $existingStart = $item->closed_from;
            $existingEnd = $item->closed_until;

            // Two ranges overlap when each starts before the other ends.
            if (
                $newStart < $existingEnd &&
                $newEnd > $existingStart
            ) {
                throw ValidationException::withMessages([
                    'closed_from' => [
                        'This partial closure overlaps an existing closure.',
                    ],
                ]);
            }
        }
    }

    /**
     * Regenerate slots for one exception.
     */
    private function regenerateForException(
        ScheduleException $exception
    ): array {
        return $this->regenerateForScopes([
            [
                'service_id' => $exception->service_id,
                'date' => $exception->exception_date,
            ],
        ]);
    }

    /**
     * Regenerate slots for one or more affected service/date scopes.
     */
    private function regenerateForScopes(array $scopes): array
    {
        $reports = [];

        foreach ($scopes as $scope) {
            $serviceId = $scope['service_id'] !== null
                ? (int) $scope['service_id']
                : null;

            $date = $scope['date'] instanceof \DateTimeInterface
                ? $scope['date']->format('Y-m-d')
                : substr((string) $scope['date'], 0, 10);

            $key = ($serviceId ?? 'all') . ':' . $date;

            // Avoid regenerating the same scope twice.
            if (isset($reports[$key])) {
                continue;
            }

            $reports[$key] = $this->slotGenerationService->generate(
                $serviceId,
                $date,
                $date
            );
        }

        return $reports;
    }

    /**
     * Write an audit log entry.
     */
    private function recordAudit(
        Request $request,
        string $action,
        ScheduleException $exception,
        ?array $oldValues,
        ?array $newValues
    ): void {
        AuditLog::create([
            'user_id' => $request->user()->id,
            'action' => $action,
            'module' => 'schedule_exceptions',
            'record_type' => ScheduleException::class,
            'record_id' => $exception->id,
            'old_values' => $oldValues,
            'new_values' => $newValues,
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'created_at' => now(),
        ]);
    }
}
