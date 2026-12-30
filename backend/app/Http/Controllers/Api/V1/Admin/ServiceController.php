<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Service;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ServiceController extends Controller
{
    /**
     * Display a paginated list of services.
     */
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'service_category_id' => ['nullable', 'integer', 'exists:service_categories,id'],
            'is_active' => ['nullable', 'boolean'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $services = Service::query()
            ->with('category:id,name_en,name_ne')
            ->withCount('appointments')
            ->when($validated['search'] ?? null, function ($query, $search) {
                $query->where(function ($subQuery) use ($search) {
                    $subQuery
                        ->where('name_en', 'like', "%{$search}%")
                        ->orWhere('name_ne', 'like', "%{$search}%")
                        ->orWhere('slug', 'like', "%{$search}%");
                });
            })
            ->when(
                isset($validated['service_category_id']),
                fn ($query) => $query->where(
                    'service_category_id',
                    $validated['service_category_id']
                )
            )
            ->when(
                array_key_exists('is_active', $validated),
                fn ($query) => $query->where(
                    'is_active',
                    $validated['is_active']
                )
            )
            ->orderBy('sort_order')
            ->orderBy('name_en')
            ->paginate($validated['per_page'] ?? 15);

        return response()->json([
            'success' => true,
            'data' => $services,
        ]);
    }


    /**
     * Store a new service.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'service_category_id' => [
                'required',
                'integer',
                'exists:service_categories,id',
            ],

            'name_en' => ['required', 'string', 'max:255'],
            'name_ne' => ['required', 'string', 'max:255'],

            'slug' => [
                'required',
                'string',
                'max:255',
                'alpha_dash',
                'unique:services,slug',
            ],

            'description_en' => ['nullable', 'string'],
            'description_ne' => ['nullable', 'string'],

            'preparation_en' => ['nullable', 'string'],
            'preparation_ne' => ['nullable', 'string'],

            'duration_minutes' => ['nullable', 'integer', 'min:1', 'max:1440'],

            'requires_confirmation' => ['sometimes', 'boolean'],

            'image_path' => ['nullable', 'string', 'max:2048'],
            'image_alt_en' => ['nullable', 'string', 'max:255'],
            'image_alt_ne' => ['nullable', 'string', 'max:255'],

            'is_active' => ['sometimes', 'boolean'],
            'sort_order' => ['sometimes', 'integer', 'min:0'],
        ]);

        $service = DB::transaction(function () use ($validated) {
            $service = Service::create([
                ...$validated,
                'requires_confirmation' => $validated['requires_confirmation'] ?? true,
                'is_active' => $validated['is_active'] ?? true,
                'sort_order' => $validated['sort_order'] ?? 0,
            ]);

            $this->recordAudit(
                action: 'created',
                service: $service,
                oldValues: null,
                newValues: $service->only([
                    'service_category_id',
                    'name_en',
                    'name_ne',
                    'slug',
                    'is_active',
                ])
            );

            return $service;
        });

        return response()->json([
            'success' => true,
            'message' => 'Service created successfully.',
            'data' => $service->load('category'),
        ], 201);
    }


    /**
     * Display one service.
     */
    public function show(int $id): JsonResponse
    {
        $service = Service::query()
            ->with([
                'category',
                'schedules',
            ])
            ->withCount('appointments')
            ->findOrFail($id);

        return response()->json([
            'success' => true,
            'data' => $service,
        ]);
    }


    /**
     * Update service information.
     */
    public function update(Request $request, int $id): JsonResponse
    {
        $service = Service::findOrFail($id);

        $validated = $request->validate([
            'service_category_id' => [
                'sometimes',
                'required',
                'integer',
                'exists:service_categories,id',
            ],

            'name_en' => ['sometimes', 'required', 'string', 'max:255'],
            'name_ne' => ['sometimes', 'required', 'string', 'max:255'],

            'slug' => [
                'sometimes',
                'required',
                'string',
                'max:255',
                'alpha_dash',
                Rule::unique('services', 'slug')->ignore($service->id),
            ],

            'description_en' => ['sometimes', 'nullable', 'string'],
            'description_ne' => ['sometimes', 'nullable', 'string'],

            'preparation_en' => ['sometimes', 'nullable', 'string'],
            'preparation_ne' => ['sometimes', 'nullable', 'string'],

            'duration_minutes' => [
                'sometimes',
                'nullable',
                'integer',
                'min:1',
                'max:1440',
            ],

            'requires_confirmation' => ['sometimes', 'boolean'],

            'image_path' => ['sometimes', 'nullable', 'string', 'max:2048'],
            'image_alt_en' => ['sometimes', 'nullable', 'string', 'max:255'],
            'image_alt_ne' => ['sometimes', 'nullable', 'string', 'max:255'],

            'is_active' => ['sometimes', 'boolean'],
            'sort_order' => ['sometimes', 'integer', 'min:0'],
        ]);

        $updatedService = DB::transaction(function () use ($service, $validated) {
            $oldValues = $service->only(array_keys($validated));

            $service->update($validated);

            $this->recordAudit(
                action: 'updated',
                service: $service,
                oldValues: $oldValues,
                newValues: $service->only(array_keys($validated))
            );

            return $service->fresh('category');
        });

        return response()->json([
            'success' => true,
            'message' => 'Service updated successfully.',
            'data' => $updatedService,
        ]);
    }


    /**
     * Activate or deactivate a service.
     */
    public function updateStatus(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'is_active' => ['required', 'boolean'],
        ]);

        $service = DB::transaction(function () use ($id, $validated) {
            $service = Service::query()
                ->lockForUpdate()
                ->findOrFail($id);

            $oldStatus = $service->is_active;

            $newStatus = (bool) $validated['is_active'];

            if ($oldStatus === $newStatus) {
                return $service;
            }

            $service->update([
                'is_active' => $newStatus,
            ]);

            $this->recordAudit(
                action: $newStatus ? 'activated' : 'deactivated',
                service: $service,
                oldValues: ['is_active' => $oldStatus],
                newValues: ['is_active' => $newStatus]
            );

            return $service;
        });

        return response()->json([
            'success' => true,
            'message' => $service->is_active
                ? 'Service activated successfully.'
                : 'Service deactivated successfully.',
            'data' => $service,
        ]);
    }


    /**
     * Record service activity in the audit log.
     */
    private function recordAudit(
        string $action,
        Service $service,
        ?array $oldValues,
        ?array $newValues
    ): void {
        $user = request()->user();

        AuditLog::create([
            'user_id' => $user?->id,
            'action' => $action,
            'module' => 'services',
            'record_type' => Service::class,
            'record_id' => $service->id,
            'old_values' => $oldValues,
            'new_values' => $newValues,
            'ip_address' => request()->ip(),
            'user_agent' => request()->userAgent(),
        ]);
    }
}
