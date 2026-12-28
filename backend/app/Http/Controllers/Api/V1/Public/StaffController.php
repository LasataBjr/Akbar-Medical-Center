<?php

namespace App\Http\Controllers\Api\V1\Public;

use App\Http\Controllers\Controller;
use App\Models\StaffMember;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Storage;

class StaffController extends Controller
{
    /**
     * Display published staff members.
     */
    public function index(): JsonResponse
    {
        $staff = StaffMember::query()
            ->where('is_active', true)
            ->where('is_published', true)
            ->where(function ($query) {
                $query
                    ->whereNull('published_at')
                    ->orWhere('published_at', '<=', now());
            })
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $data = $staff->map(function ($member) {
            return [
                'id' => $member->id,
                'name' => $member->name,
                'position' => $member->position,

                'image_url' => $member->image_path
                    ? Storage::disk('public')->url($member->image_path)
                    : null,

                'image_alt' => $member->image_alt,
            ];
        });

        return response()->json([
            'success' => true,
            'data' => $data,
        ]);
    }
}
