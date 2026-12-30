<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Spatie\Permission\Models\Role;

class StaffAccountController extends Controller
{
    /**
     * List receptionist accounts.
     */
    public function index(Request $request): JsonResponse
    {
        $query = User::role('Receptionist');

        if ($request->filled('search')) {
            $search = $request->input('search');

            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%");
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

        $accounts = $query
            ->select([
                'id',
                'name',
                'email',
                'phone',
                'is_active',
                'last_login_at',
                'created_at',
            ])
            ->orderBy('name')
            ->paginate($request->integer('per_page', 15));

        return response()->json([
            'success' => true,
            'data' => $accounts,
        ]);
    }

    /**
     * Create a receptionist login account.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required',
                'email',
                'max:255',
                'unique:users,email',
            ],
            'phone' => ['nullable', 'string', 'max:30'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $account = DB::transaction(function () use ($validated, $request) {
            $role = Role::findByName('Receptionist', 'web');

            $account = User::create([
                'name' => $validated['name'],
                'email' => $validated['email'],
                'phone' => $validated['phone'] ?? null,
                'password' => Hash::make($validated['password']),
                'is_active' => $validated['is_active'] ?? true,
            ]);

            $account->assignRole($role);

            $this->recordAudit(
                action: 'receptionist_account_created',
                account: $account,
                newValues: [
                    'name' => $account->name,
                    'email' => $account->email,
                    'phone' => $account->phone,
                    'is_active' => $account->is_active,
                    'role' => 'Receptionist',
                ],
                request: $request
            );

            return $account;
        });

        return response()->json([
            'success' => true,
            'message' => 'Receptionist account created successfully.',
            'data' => $this->accountData($account),
        ], 201);
    }

    /**
     * View one receptionist account.
     */
    public function show(int $id): JsonResponse
    {
        $account = User::role('Receptionist')
            ->findOrFail($id);

        return response()->json([
            'success' => true,
            'data' => $this->accountData($account),
        ]);
    }

    /**
     * Update receptionist account details.
     *
     * The account role cannot be changed through this endpoint.
     */
    public function update(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'email' => [
                'sometimes',
                'required',
                'email',
                'max:255',
                Rule::unique('users', 'email')->ignore($id),
            ],
            'phone' => ['sometimes', 'nullable', 'string', 'max:30'],
            'password' => [
                'sometimes',
                'required',
                'string',
                'min:8',
                'confirmed',
            ],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $account = DB::transaction(function () use (
            $id,
            $validated,
            $request
        ) {
            $account = User::role('Receptionist')
                ->whereKey($id)
                ->lockForUpdate()
                ->firstOrFail();

            $oldValues = [
                'name' => $account->name,
                'email' => $account->email,
                'phone' => $account->phone,
                'is_active' => $account->is_active,
            ];

            $updates = [];

            foreach (['name', 'email', 'phone', 'is_active'] as $field) {
                if (array_key_exists($field, $validated)) {
                    $updates[$field] = $validated[$field];
                }
            }

            if (isset($validated['password'])) {
                $updates['password'] = Hash::make(
                    $validated['password']
                );
            }

            $account->update($updates);

            $newValues = [
                'name' => $account->name,
                'email' => $account->email,
                'phone' => $account->phone,
                'is_active' => $account->is_active,
            ];

            $this->recordAudit(
                action: 'receptionist_account_updated',
                account: $account,
                oldValues: $oldValues,
                newValues: $newValues,
                request: $request
            );

            return $account->fresh();
        });

        return response()->json([
            'success' => true,
            'message' => 'Receptionist account updated successfully.',
            'data' => $this->accountData($account),
        ]);
    }

    /**
     * Deactivate a receptionist account.
     *
     * The account is retained, but the user can no longer log in.
     */
    public function deactivate(Request $request, int $id): JsonResponse
    {
        $account = DB::transaction(function () use ($id, $request) {
            $account = User::role('Receptionist')
                ->whereKey($id)
                ->lockForUpdate()
                ->firstOrFail();

            if (!$account->is_active) {
                return $account;
            }

            $oldValues = [
                'is_active' => $account->is_active,
            ];

            $account->update([
                'is_active' => false,
            ]);

            $this->recordAudit(
                action: 'receptionist_account_deactivated',
                account: $account,
                oldValues: $oldValues,
                newValues: [
                    'is_active' => false,
                ],
                request: $request
            );

            return $account->fresh();
        });

        return response()->json([
            'success' => true,
            'message' => 'Receptionist account deactivated successfully.',
            'data' => $this->accountData($account),
        ]);
    }

    /**
     * Return safe account fields.
     */
    private function accountData(User $account): array
    {
        return [
            'id' => $account->id,
            'name' => $account->name,
            'email' => $account->email,
            'phone' => $account->phone,
            'is_active' => $account->is_active,
            'last_login_at' => $account->last_login_at,
            'created_at' => $account->created_at,
            'roles' => $account->getRoleNames(),
        ];
    }

    /**
     * Record account activity in the audit log.
     */
    private function recordAudit(
        string $action,
        User $account,
        ?array $oldValues = null,
        ?array $newValues = null,
        ?Request $request = null
    ): void {
        AuditLog::create([
            'user_id' => auth()->id(),
            'action' => $action,
            'module' => 'staff_accounts',
            'record_type' => User::class,
            'record_id' => $account->id,
            'old_values' => $oldValues,
            'new_values' => $newValues,
            'ip_address' => $request?->ip(),
            'user_agent' => $request?->userAgent(),
            'created_at' => now(),
        ]);
    }
}
