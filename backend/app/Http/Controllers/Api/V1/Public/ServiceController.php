<?php

namespace App\Http\Controllers\Api\V1\Public;

use App\Http\Controllers\Controller;
use App\Models\Service;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class ServiceController extends Controller
{
    /**
     * Display all active services.
     *
     * Optional filters:
     * - locale: en | ne
     * - category: category slug
     */
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'locale' => ['sometimes', 'required', 'string', 'in:en,ne'],
            'category' => ['sometimes', 'required', 'string', 'max:255'],
        ]);

        $locale = $validated['locale'] ?? 'en';

        $services = Service::query()
            ->where('is_active', true)
            ->whereHas('category', function ($query) {
                $query->where('is_active', true);
            })
            ->with([
                'category:id,slug,name_en,name_ne',
            ])
            ->when(
                isset($validated['category']),
                function ($query) use ($validated) {
                    $query->whereHas('category', function ($categoryQuery) use ($validated) {
                        $categoryQuery->where(
                            'slug',
                            $validated['category']
                        );
                    });
                }
            )
            ->orderBy('sort_order')
            ->orderBy('id')
            ->paginate(12);

        $services->getCollection()->transform(
            fn (Service $service) => $this->formatService($service, $locale)
        );

        return response()->json([
            'success' => true,
            'locale' => $locale,
            'data' => $services,
        ]);
    }

    /**
     * Display a single active service by slug.
     */
    public function show(Request $request, string $slug): JsonResponse
    {
        $validated = $request->validate([
            'locale' => ['sometimes', 'required', 'string', 'in:en,ne'],
        ]);

        $locale = $validated['locale'] ?? 'en';

        $service = Service::query()
            ->where('slug', $slug)
            ->where('is_active', true)
            ->whereHas('category', function ($query) {
                $query->where('is_active', true);
            })
            ->with([
                'category:id,slug,name_en,name_ne',
            ])
            ->firstOrFail();

        return response()->json([
            'success' => true,
            'locale' => $locale,
            'data' => $this->formatService($service, $locale),
        ]);
    }

    /**
     * Format service data for public API responses.
     */
    private function formatService(Service $service, string $locale): array
    {
        $isNepali = $locale === 'ne';

        return [
            'id' => $service->id,
            'slug' => $service->slug,

            'name' => $isNepali
                ? $service->name_ne
                : $service->name_en,

            'description' => $isNepali
                ? ($service->description_ne ?: $service->description_en)
                : $service->description_en,

            'image' => $service->image_path
                ? Storage::disk('public')->url($service->image_path)
                : null,

            'image_alt' => $isNepali
                ? ($service->image_alt_ne ?: $service->image_alt_en)
                : $service->image_alt_en,

            'duration_minutes' => $service->duration_minutes,

            'requires_confirmation' => $service->requires_confirmation,

            'preparation' => $isNepali
                ? ($service->preparation_ne ?: $service->preparation_en)
                : $service->preparation_en,

            'category' => [
                'slug' => $service->category->slug,

                'name' => $isNepali
                    ? $service->category->name_ne
                    : $service->category->name_en,
            ],
        ];
    }
}
