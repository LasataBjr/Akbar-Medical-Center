<?php

namespace App\Http\Controllers\Api\V1\Public;

use App\Http\Controllers\Controller;
use App\Models\Service;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ScheduleController extends Controller
{
    public function availability(Request $request, string $slug): JsonResponse
    {
        $input = $request->validate([
            'from' => ['sometimes', 'required', 'date_format:Y-m-d'],
            'until' => ['sometimes', 'required', 'date_format:Y-m-d'],
            'locale' => ['sometimes', 'required', 'in:en,ne'],
        ]);

        $timezone = config('app.timezone');
        $today = CarbonImmutable::today($timezone);
        $locale = $input['locale'] ?? 'en';

        $from = isset($input['from'])
            ? CarbonImmutable::parse($input['from'], $timezone)->startOfDay()
            : $today;

        $until = isset($input['until'])
            ? CarbonImmutable::parse($input['until'], $timezone)->startOfDay()
            : $from->addDays(13);

        if ($from->lt($today)) {
            return response()->json([
                'message' => 'The start date cannot be in the past.',
            ], 422);
        }

        if ($until->lt($from)) {
            return response()->json([
                'message' => 'The end date cannot be before the start date.',
            ], 422);
        }

        if ($from->diffInDays($until) > 30) {
            return response()->json([
                'message' => 'The requested date range cannot exceed 31 days.',
            ], 422);
        }

        $service = Service::query()
            ->where('slug', $slug)
            ->where('is_active', true)
            ->whereHas('category', fn ($query) =>
                $query->where('is_active', true)
            )
            ->first();

        if (!$service) {
            return response()->json([
                'message' => 'Service not found.',
            ], 404);
        }

        $serviceName = $locale === 'ne'
            ? ($service->name_ne ?: $service->name_en)
            : $service->name_en;

        $slots = $service->timeSlots()
            ->where('is_available', true)
            ->where('start_at', '>', now($timezone))
            ->where('start_at', '>=', $from)
            ->where('start_at', '<', $until->addDay())
            ->withCount([
                'appointments as occupied_count' => fn ($query) =>
                    $query->whereIn('status', [
                        'pending',
                        'confirmed',
                        'checked_in',
                        'completed',
                        'no_show',
                    ]),
            ])
            ->orderBy('start_at')
            ->get()
            ->filter(fn ($slot) =>
                $slot->capacity > $slot->occupied_count
            )
            ->map(fn ($slot) => [
                'id' => $slot->id,
                'start_at' => $slot->start_at->toIso8601String(),
                'end_at' => $slot->end_at->toIso8601String(),
                'remaining_capacity' =>
                    $slot->capacity - $slot->occupied_count,
            ])
            ->values();

        return response()->json([
            'success' => true,
            'locale' => $locale,

            'data' => [
                'service' => [
                    'id' => $service->id,
                    'slug' => $service->slug,
                    'name' => $serviceName,
                ],

                'date_range' => [
                    'from' => $from->toDateString(),
                    'until' => $until->toDateString(),
                ],

                'slots' => $slots,
            ],
        ]);
    }
}
