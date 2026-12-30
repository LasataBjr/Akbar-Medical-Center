<?php

namespace App\Http\Controllers\Api\V1\Developer;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        abort_unless(
            $request->user()->is_active,
            403,
            'Your account is inactive.'
        );

        return response()->json([
            'success' => true,
            'message' => 'Developer dashboard accessed successfully.',
            'data' => [
                'user' => [
                    'name' => $request->user()->name,
                    'role' => 'Super Admin',
                ],
                'modules' => [
                    'system_health' => 'planned',
                    'project_settings' => 'planned',
                    'project_status' => 'planned',
                    'admin_accounts' => 'planned',
                    'audit_logs' => 'planned',
                ],
            ],
        ]);
    }
}