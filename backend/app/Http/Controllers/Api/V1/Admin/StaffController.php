<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\StaffMember;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class StaffController extends Controller
{
    /**
     * Display staff profiles with optional filters.
     */
    public function index(Request $request): JsonResponse
    {
        $query = StaffMember::query();

        if ($request->filled('search')) {
            $search = $request->input('search');

            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('position', 'like', "%{$search}%");
            });
        }

        if ($request->has('is_active')) {
            $query->where(
                'is_active',
                filter_var(
                    $request->input('is_active'),
                    FILTER_VALIDATE_BOOLEAN
                )
            );
        }

        if ($request->has('is_published')) {
            $query->where(
                'is_published',
                filter_var(
                    $request->input('is_published'),
                    FILTER_VALIDATE_BOOLEAN
                )
            );
        }

        $staff = $query
            ->orderBy('sort_order')
            ->orderBy('name')
            ->paginate($request->integer('per_page', 15));

        return response()->json([
            'success' => true,
            'data' => $staff,
        ]);
    }

    /**
     * Create a staff profile.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'position' => ['required', 'string', 'max:255'],
            'image_path' => ['nullable', 'string', 'max:2048'],
            'image_alt' => ['nullable', 'string', 'max:255'],
            'sort_order' => ['sometimes', 'integer', 'min:0'],
            'is_active' => ['sometimes', 'boolean'],
            'is_published' => ['sometimes', 'boolean'],
        ]);

        $staff = DB::transaction(function () use ($validated, $request) {
            $validated['sort_order'] ??= 0;
            $validated['is_active'] ??= true;
            $validated['is_published'] ??= false;

            $validated['published_at'] = $validated['is_published']
                ? now()
                : null;

            $staff = StaffMember::create($validated);

            $this->recordAudit(
                action: 'staff_profile_created',
                staff: $staff,
                newValues: $staff->only([
                    'name',
                    'position',
                    'image_path',
                    'image_alt',
                    'sort_order',
                    'is_active',
                    'is_published',
                    'published_at',
                ]),
                request: $request
            );

            return $staff;
        });

        return response()->json([
            'success' => true,
            'message' => 'Staff profile created successfully.',
            'data' => $staff,
        ], 201);
    }

    /**
     * Display one staff profile.
     */
    public function show(int $id): JsonResponse
    {
        $staff = StaffMember::findOrFail($id);

        return response()->json([
            'success' => true,
            'data' => $staff,
        ]);
    }

    /**
     * Update a staff profile.
     */
    public function update(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'position' => ['sometimes', 'required', 'string', 'max:255'],
            'image_path' => ['sometimes', 'nullable', 'string', 'max:2048'],
            'image_alt' => ['sometimes', 'nullable', 'string', 'max:255'],
            'sort_order' => ['sometimes', 'integer', 'min:0'],
            'is_active' => ['sometimes', 'boolean'],
            'is_published' => ['sometimes', 'boolean'],
        ]);

        $staff = DB::transaction(function () use ($id, $validated, $request) {
            $staff = StaffMember::whereKey($id)
                ->lockForUpdate()
                ->firstOrFail();

            $oldValues = $staff->only([
                'name',
                'position',
                'image_path',
                'image_alt',
                'sort_order',
                'is_active',
                'is_published',
                'published_at',
            ]);

            if (array_key_exists('is_published', $validated)) {
                $validated['published_at'] = $validated['is_published']
                    ? ($staff->published_at ?? now())
                    : null;
            }

            $staff->update($validated);

            $this->recordAudit(
                action: 'staff_profile_updated',
                staff: $staff,
                oldValues: $oldValues,
                newValues: $staff->only([
                    'name',
                    'position',
                    'image_path',
                    'image_alt',
                    'sort_order',
                    'is_active',
                    'is_published',
                    'published_at',
                ]),
                request: $request
            );

            return $staff->fresh();
        });

        return response()->json([
            'success' => true,
            'message' => 'Staff profile updated successfully.',
            'data' => $staff,
        ]);
    }

    /**
     * Deactivate a staff profile.
     *
     * The profile is retained in the database.
     */
    public function deactivate(Request $request, int $id): JsonResponse
    {
        $staff = DB::transaction(function () use ($id, $request) {
            $staff = StaffMember::whereKey($id)
                ->lockForUpdate()
                ->firstOrFail();

            if (!$staff->is_active) {
                return $staff;
            }

            $oldValues = [
                'is_active' => $staff->is_active,
            ];

            $staff->update([
                'is_active' => false,
            ]);

            $this->recordAudit(
                action: 'staff_profile_deactivated',
                staff: $staff,
                oldValues: $oldValues,
                newValues: [
                    'is_active' => false,
                ],
                request: $request
            );

            return $staff->fresh();
        });

        return response()->json([
            'success' => true,
            'message' => 'Staff profile deactivated successfully.',
            'data' => $staff,
        ]);
    }

    /**
     * Record staff profile activity in the audit log.
     */
    private function recordAudit(
        string $action,
        StaffMember $staff,
        ?array $oldValues = null,
        ?array $newValues = null,
        ?Request $request = null
    ): void {
        AuditLog::create([
            'user_id' => auth()->id(),
            'action' => $action,
            'module' => 'staff',
            'record_type' => StaffMember::class,
            'record_id' => $staff->id,
            'old_values' => $oldValues,
            'new_values' => $newValues,
            'ip_address' => $request?->ip(),
            'user_agent' => $request?->userAgent(),
            'created_at' => now(),
        ]);
    }
}
