<?php

namespace App\Http\Controllers\Api\V1\Public;

use App\Http\Controllers\Controller;
use App\Models\ServiceCategory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ServiceCategoryController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'locale' => ['sometimes', 'required', 'string', 'in:en,ne'],
        ]);

        $locale = $validated['locale'] ?? 'en';

        $categories = ServiceCategory::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get([
                'id',
                'slug',
                'name_en',
                'name_ne',
                'description_en',
                'description_ne',
                'sort_order',
            ])
            ->map(function (ServiceCategory $category) use ($locale) {
                return [
                    'id' => $category->id,
                    'slug' => $category->slug,
                    'name' => $locale === 'ne'
                        ? $category->name_ne
                        : $category->name_en,
                    'description' => $locale === 'ne'
                        ? ($category->description_ne ?: $category->description_en)
                        : $category->description_en,
                    'sort_order' => $category->sort_order,
                ];
            });

        return response()->json([
            'success' => true,
            'locale' => $locale,
            'data' => $categories,
        ]);
    }
}
