<?php

namespace App\Http\Controllers\Api\V1\Public;

use App\Http\Controllers\Controller;
use App\Models\ContentPage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ContentPageController extends Controller
{
    /**
     * Display a published content page.
     */
    public function show(Request $request, string $slug): JsonResponse
    {
        $locale = $request->query('locale', 'en');

        if (! in_array($locale, ['en', 'ne'], true)) {
            return response()->json([
                'success' => false,
                'message' => 'Unsupported language.',
            ], 422);
        }

        $page = ContentPage::query()
            ->where('slug', $slug)
            ->where('is_published', true)
            ->where(function ($query) {
                $query->whereNull('published_at')
                    ->orWhere('published_at', '<=', now());
            })
            ->with('translations')
            ->first();

        if (! $page) {
            return response()->json([
                'success' => false,
                'message' => 'Page not found.',
            ], 404);
        }

        $translation = $page->translations
            ->firstWhere('locale', $locale);

        // Fall back to English if the requested translation is missing.
        if (! $translation && $locale !== 'en') {
            $translation = $page->translations
                ->firstWhere('locale', 'en');
        }

        if (! $translation) {
            return response()->json([
                'success' => false,
                'message' => 'Page content is not available.',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'data' => [
                'slug' => $page->slug,
                'page_type' => $page->page_type,
                'locale' => $translation->locale,
                'title' => $translation->title,
                'content' => $translation->content,

                'featured_image' => [
                    'path' => $page->featured_image_path,
                    'alt' => $translation->locale === 'ne'
                        ? $page->featured_image_alt_ne
                        : $page->featured_image_alt_en,
                ],

                'banner_image' => [
                    'path' => $page->banner_image_path,
                    'alt' => $translation->locale === 'ne'
                        ? $page->banner_image_alt_ne
                        : $page->banner_image_alt_en,
                ],
            ],
        ]);
    }
}
