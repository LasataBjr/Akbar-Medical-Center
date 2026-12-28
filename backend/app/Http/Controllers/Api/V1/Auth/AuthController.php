<?php

namespace App\Http\Controllers\Api\V1\Auth; 

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AuthController extends Controller
{
     /**
     * Authenticate a staff member.
     */
    public function login(Request $request): JsonResponse
    {
        // Validate login input
        $validated = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        // Authenticate only active accounts
        $credentials = [
            'email' => $validated['email'],
            'password' => $validated['password'],
            'is_active' => true,
        ];

        //Verifies credentials using Laravel's session-based authentication
        if (!Auth::guard('web')->attempt($credentials)) {
            return response()->json([
                'message' => 'Invalid email or password.',
            ], 401);
        }

        // Regenerate session ID after successful login
        $request->session()->regenerate();

        /** @var User $user */
        $user = Auth::guard('web')->user();

        // Update last login timestamp
        $user->forceFill([
            'last_login_at' => now(),
        ])->save();

        return response()->json([
            'message' => 'Login successful.',
            'user' => $this->formatUser($user),
        ], 200);
    }

    /**
     * Log out the authenticated staff member.
     */
    public function logout(Request $request): JsonResponse
    {
        Auth::guard('web')->logout();

        // Invalidate the session and regenerate the CSRF token to prevent session fixation attacks
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->json([
            'message' => 'Logout successful.',
        ], 200);
    }

    /**
     * Return the currently authenticated staff member.
     */
    public function me(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return response()->json([
            'user' => $this->formatUser($user),
        ], 200);
    }

    /**
     * Format staff information for API responses.
     * 
     * @return array<string, mixed>
     */
    private function formatUser(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'phone' => $user->phone,
            'last_login_at' => $user->last_login_at?->toIso8601String(),
            'roles' => $user->getRoleNames(),
            'permissions' => $user->getAllPermissions()->pluck('name'),
        ];
    }
}
