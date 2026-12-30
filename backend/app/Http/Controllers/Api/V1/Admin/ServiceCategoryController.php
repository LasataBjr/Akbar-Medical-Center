<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\ServiceCategory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ServiceCategoryController extends Controller
{
    /**
     * Display all service categories.
     */
    public function index(): JsonResponse
    {
        $categories = ServiceCategory::query()
            ->orderBy('sort_order')
            ->orderBy('name_en')
            ->paginate(15);

        return response()->json([
            'message' => 'Service categories retrieved successfully.',
            'data' => $categories,
        ]);
    }

    /**
     * Store a new service category.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name_en' => ['required', 'string', 'max:255'],
            'name_ne' => ['required', 'string', 'max:255'],
            'slug' => ['required', 'string', 'max:255', 'alpha_dash', 'unique:service_categories,slug'],
            'description_en' => ['nullable', 'string'],
            'description_ne' => ['nullable', 'string'],
            'sort_order' => ['sometimes', 'integer', 'min:0'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $category = new ServiceCategory();

        $category->name_en = $validated['name_en'];
        $category->name_ne = $validated['name_ne'];
        $category->slug = $validated['slug'];
        $category->description_en = $validated['description_en'] ?? null;
        $category->description_ne = $validated['description_ne'] ?? null;
        $category->sort_order = $validated['sort_order'] ?? 0;
        $category->is_active = $validated['is_active'] ?? true;
        $category->updated_by_user_id = $request->user()->id;

        $category->save();

        return response()->json([
            'message' => 'Service category created successfully.',
            'data' => $category,
        ], 201);
    }

    /**
     * Display a specific service category.
     */
    public function show(int $id): JsonResponse
    {
        $category = ServiceCategory::findOrFail($id);

        return response()->json([
            'message' => 'Service category retrieved successfully.',
            'data' => $category,
        ]);
    }

    /**
     * Update an existing service category.
     */
    public function update(Request $request, int $id): JsonResponse
    {
        $category = ServiceCategory::findOrFail($id);

        $validated = $request->validate([
            'name_en' => ['sometimes', 'required', 'string', 'max:255'],
            'name_ne' => ['sometimes', 'required', 'string', 'max:255'],
            'slug' => [
                'sometimes',
                'required',
                'string',
                'max:255',
                'alpha_dash',
                Rule::unique('service_categories', 'slug')->ignore($category->id),
            ],
            'description_en' => ['sometimes', 'nullable', 'string'],
            'description_ne' => ['sometimes', 'nullable', 'string'],
            'sort_order' => ['sometimes', 'integer', 'min:0'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $category->fill($validated);
        $category->updated_by_user_id = $request->user()->id;
        $category->save();

        return response()->json([
            'message' => 'Service category updated successfully.',
            'data' => $category->fresh(),
        ]);
    }

    /**
     * Deactivate a service category.
     */
    public function deactivate(Request $request, int $id): JsonResponse
    {
        $category = ServiceCategory::findOrFail($id);

        if (! $category->is_active) {
            return response()->json([
                'message' => 'This service category is already inactive.',
                'data' => $category,
            ]);
        }

        $category->is_active = false;
        $category->updated_by_user_id = $request->user()->id;
        $category->save();

        return response()->json([
            'message' => 'Service category deactivated successfully.',
            'data' => $category->fresh(),
        ]);
    }
}