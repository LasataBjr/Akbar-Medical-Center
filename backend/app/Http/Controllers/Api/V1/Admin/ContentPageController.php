<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\ContentPage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ContentPageController extends Controller
{
    /**
     * List website content pages.
     */
    public function index(Request $request): JsonResponse
    {
        $query = ContentPage::with('translations');

        if ($request->filled('search')) {
            $search = $request->input('search');

            $query->where(function ($q) use ($search) {
                $q->where('slug', 'like', "%{$search}%")
                    ->orWhereHas('translations', function ($translationQuery) use ($search) {
                        $translationQuery
                            ->where('title', 'like', "%{$search}%");
                    });
            });
        }

        if ($request->filled('page_type')) {
            $query->where('page_type', $request->input('page_type'));
        }

        if ($request->has('is_published')) {
            $query->where(
                'is_published',
                filter_var(
                    $request->input('is_published'),
                    FILTER_VALIDATE_BOOLEAN
                )
            );
        }

        $pages = $query
            ->orderBy('slug')
            ->paginate($request->integer('per_page', 15));

        return response()->json([
            'success' => true,
            'data' => $pages,
        ]);
    }

    /**
     * Create a website content page with translations.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'slug' => [
                'required',
                'string',
                'max:255',
                'alpha_dash',
                'unique:content_pages,slug',
            ],
            'page_type' => ['required', 'string', 'max:100'],

            'featured_image_path' => ['nullable', 'string', 'max:2048'],
            'featured_image_alt_en' => ['nullable', 'string', 'max:255'],
            'featured_image_alt_ne' => ['nullable', 'string', 'max:255'],

            'banner_image_path' => ['nullable', 'string', 'max:2048'],
            'banner_image_alt_en' => ['nullable', 'string', 'max:255'],
            'banner_image_alt_ne' => ['nullable', 'string', 'max:255'],

            'translations' => ['required', 'array'],
            'translations.en' => ['required', 'array'],
            'translations.ne' => ['required', 'array'],

            'translations.en.title' => ['required', 'string', 'max:255'],
            'translations.en.content' => ['nullable', 'string'],
            'translations.en.meta_title' => ['nullable', 'string', 'max:255'],
            'translations.en.meta_description' => ['nullable', 'string', 'max:500'],

            'translations.ne.title' => ['required', 'string', 'max:255'],
            'translations.ne.content' => ['nullable', 'string'],
            'translations.ne.meta_title' => ['nullable', 'string', 'max:255'],
            'translations.ne.meta_description' => ['nullable', 'string', 'max:500'],
        ]);

        $page = DB::transaction(function () use ($validated, $request) {
            $translations = $validated['translations'];
            unset($validated['translations']);

            $validated['is_published'] = false;
            $validated['published_at'] = null;
            $validated['updated_by_user_id'] = $request->user()->id;

            $page = ContentPage::create($validated);

            foreach (['en', 'ne'] as $locale) {
                $page->translations()->create([
                    'locale' => $locale,
                    'title' => $translations[$locale]['title'],
                    'content' => $translations[$locale]['content'] ?? null,
                    'meta_title' => $translations[$locale]['meta_title'] ?? null,
                    'meta_description' => $translations[$locale]['meta_description'] ?? null,
                ]);
            }

            $this->recordAudit(
                action: 'content_page_created',
                page: $page,
                newValues: [
                    'slug' => $page->slug,
                    'page_type' => $page->page_type,
                    'is_published' => $page->is_published,
                    'translations' => $translations,
                ],
                request: $request
            );

            return $page->load('translations');
        });

        return response()->json([
            'success' => true,
            'message' => 'Content page created successfully.',
            'data' => $page,
        ], 201);
    }

    /**
     * Display one content page.
     */
    public function show(int $id): JsonResponse
    {
        $page = ContentPage::with('translations')
            ->findOrFail($id);

        return response()->json([
            'success' => true,
            'data' => $page,
        ]);
    }

    /**
     * Update page details and translations.
     */
    public function update(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'slug' => [
                'sometimes',
                'required',
                'string',
                'max:255',
                'alpha_dash',
                Rule::unique('content_pages', 'slug')->ignore($id),
            ],
            'page_type' => ['sometimes', 'required', 'string', 'max:100'],

            'featured_image_path' => ['sometimes', 'nullable', 'string', 'max:2048'],
            'featured_image_alt_en' => ['sometimes', 'nullable', 'string', 'max:255'],
            'featured_image_alt_ne' => ['sometimes', 'nullable', 'string', 'max:255'],

            'banner_image_path' => ['sometimes', 'nullable', 'string', 'max:2048'],
            'banner_image_alt_en' => ['sometimes', 'nullable', 'string', 'max:255'],
            'banner_image_alt_ne' => ['sometimes', 'nullable', 'string', 'max:255'],

            'translations' => ['sometimes', 'array'],
            'translations.en' => ['sometimes', 'array'],
            'translations.ne' => ['sometimes', 'array'],

            'translations.en.title' => ['sometimes', 'required', 'string', 'max:255'],
            'translations.en.content' => ['sometimes', 'nullable', 'string'],
            'translations.en.meta_title' => ['sometimes', 'nullable', 'string', 'max:255'],
            'translations.en.meta_description' => ['sometimes', 'nullable', 'string', 'max:500'],

            'translations.ne.title' => ['sometimes', 'required', 'string', 'max:255'],
            'translations.ne.content' => ['sometimes', 'nullable', 'string'],
            'translations.ne.meta_title' => ['sometimes', 'nullable', 'string', 'max:255'],
            'translations.ne.meta_description' => ['sometimes', 'nullable', 'string', 'max:500'],
        ]);

        $page = DB::transaction(function () use ($id, $validated, $request) {
            $page = ContentPage::whereKey($id)
                ->lockForUpdate()
                ->firstOrFail();

            $oldValues = [
                'slug' => $page->slug,
                'page_type' => $page->page_type,
                'featured_image_path' => $page->featured_image_path,
                'featured_image_alt_en' => $page->featured_image_alt_en,
                'featured_image_alt_ne' => $page->featured_image_alt_ne,
                'banner_image_path' => $page->banner_image_path,
                'banner_image_alt_en' => $page->banner_image_alt_en,
                'banner_image_alt_ne' => $page->banner_image_alt_ne,
                'translations' => $page->translations()
                    ->get()
                    ->keyBy('locale')
                    ->toArray(),
            ];

            $translations = $validated['translations'] ?? [];
            unset($validated['translations']);

            $validated['updated_by_user_id'] = $request->user()->id;

            $page->update($validated);

            foreach (['en', 'ne'] as $locale) {
                if (isset($translations[$locale])) {
                    $page->translations()->updateOrCreate(
                        ['locale' => $locale],
                        $translations[$locale]
                    );
                }
            }

            $newValues = [
                'slug' => $page->slug,
                'page_type' => $page->page_type,
                'featured_image_path' => $page->featured_image_path,
                'featured_image_alt_en' => $page->featured_image_alt_en,
                'featured_image_alt_ne' => $page->featured_image_alt_ne,
                'banner_image_path' => $page->banner_image_path,
                'banner_image_alt_en' => $page->banner_image_alt_en,
                'banner_image_alt_ne' => $page->banner_image_alt_ne,
                'translations' => $page->translations()
                    ->get()
                    ->keyBy('locale')
                    ->toArray(),
            ];

            $this->recordAudit(
                action: 'content_page_updated',
                page: $page,
                oldValues: $oldValues,
                newValues: $newValues,
                request: $request
            );

            return $page->fresh()->load('translations');
        });

        return response()->json([
            'success' => true,
            'message' => 'Content page updated successfully.',
            'data' => $page,
        ]);
    }

    /**
     * Publish a content page.
     */
    public function publish(Request $request, int $id): JsonResponse
    {
        $page = DB::transaction(function () use ($id, $request) {
            $page = ContentPage::whereKey($id)
                ->lockForUpdate()
                ->firstOrFail();

            if (!$page->is_published) {
                $oldValues = [
                    'is_published' => false,
                    'published_at' => $page->published_at,
                ];

                $page->update([
                    'is_published' => true,
                    'published_at' => now(),
                    'updated_by_user_id' => $request->user()->id,
                ]);

                $this->recordAudit(
                    action: 'content_page_published',
                    page: $page,
                    oldValues: $oldValues,
                    newValues: [
                        'is_published' => true,
                        'published_at' => $page->published_at,
                    ],
                    request: $request
                );
            }

            return $page->fresh()->load('translations');
        });

        return response()->json([
            'success' => true,
            'message' => 'Content page published successfully.',
            'data' => $page,
        ]);
    }

    /**
     * Unpublish a content page.
     */
    public function unpublish(Request $request, int $id): JsonResponse
    {
        $page = DB::transaction(function () use ($id, $request) {
            $page = ContentPage::whereKey($id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($page->is_published) {
                $oldValues = [
                    'is_published' => true,
                    'published_at' => $page->published_at,
                ];

                $page->update([
                    'is_published' => false,
                    'published_at' => null,
                    'updated_by_user_id' => $request->user()->id,
                ]);

                $this->recordAudit(
                    action: 'content_page_unpublished',
                    page: $page,
                    oldValues: $oldValues,
                    newValues: [
                        'is_published' => false,
                        'published_at' => null,
                    ],
                    request: $request
                );
            }

            return $page->fresh()->load('translations');
        });

        return response()->json([
            'success' => true,
            'message' => 'Content page unpublished successfully.',
            'data' => $page,
        ]);
    }

    /**
     * Record content management activity.
     */
    private function recordAudit(
        string $action,
        ContentPage $page,
        ?array $oldValues = null,
        ?array $newValues = null,
        ?Request $request = null
    ): void {
        AuditLog::create([
            'user_id' => auth()->id(),
            'action' => $action,
            'module' => 'content_pages',
            'record_type' => ContentPage::class,
            'record_id' => $page->id,
            'old_values' => $oldValues,
            'new_values' => $newValues,
            'ip_address' => $request?->ip(),
            'user_agent' => $request?->userAgent(),
            'created_at' => now(),
        ]);
    }
}
