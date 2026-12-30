<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AuditLogController extends Controller
{
    /**
     * List audit logs with optional filters.
     */
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'user_id' => ['sometimes', 'integer', 'exists:users,id'],
            'action' => ['sometimes', 'string', 'max:100'],
            'module' => ['sometimes', 'string', 'max:100'],
            'record_type' => ['sometimes', 'string', 'max:255'],
            'record_id' => ['sometimes', 'integer', 'min:1'],
            'start_date' => ['sometimes', 'required', 'date'],
            'end_date' => [
                'sometimes',
                'required',
                'date',
                'after_or_equal:start_date',
            ],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $query = AuditLog::with([
            'user:id,name,email',
        ]);

        if (!empty($validated['user_id'])) {
            $query->where('user_id', $validated['user_id']);
        }

        if (!empty($validated['action'])) {
            $query->where('action', $validated['action']);
        }

        if (!empty($validated['module'])) {
            $query->where('module', $validated['module']);
        }

        if (!empty($validated['record_type'])) {
            $query->where('record_type', $validated['record_type']);
        }

        if (!empty($validated['record_id'])) {
            $query->where('record_id', $validated['record_id']);
        }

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

        $logs = $query
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($validated['per_page'] ?? 25)
            ->withQueryString();

        return response()->json([
            'success' => true,
            'filters' => [
                'user_id' => $validated['user_id'] ?? null,
                'action' => $validated['action'] ?? null,
                'module' => $validated['module'] ?? null,
                'record_type' => $validated['record_type'] ?? null,
                'record_id' => $validated['record_id'] ?? null,
                'start_date' => $validated['start_date'] ?? null,
                'end_date' => $validated['end_date'] ?? null,
            ],
            'data' => $logs,
        ]);
    }

    /**
     * Display one audit log entry.
     */
    public function show(int $id): JsonResponse
    {
        $log = AuditLog::with([
            'user:id,name,email',
        ])->findOrFail($id);

        return response()->json([
            'success' => true,
            'data' => $log,
        ]);
    }
}
