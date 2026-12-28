<?php

namespace App\Http\Controllers\Api\V1\Public;

use App\Http\Controllers\Controller;
use App\Services\AppointmentChangeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AppointmentChangeController extends Controller
{
    public function __construct(
        private AppointmentChangeService $changeService
    ) {}

    /**
     * Submit a patient cancellation or rescheduling request.
     */
    public function store(Request $request): JsonResponse
    {
        $changeRequest = $this->changeService->submit(
            $request->all()
        );

        return response()->json([
            'success' => true,
            'message' => 'Your appointment change request has been submitted for reception review.',
            'data' => [
                'id' => $changeRequest->id,
                'request_type' => $changeRequest->request_type,
                'status' => $changeRequest->status,
                'requested_date' => $changeRequest->requested_date,
                'created_at' => $changeRequest->created_at,
            ],
        ], 201);
    }
}
