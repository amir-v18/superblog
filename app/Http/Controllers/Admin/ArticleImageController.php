<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\ArticleImageException;
use App\Http\Controllers\Controller;
use App\Models\Superblog;
use App\Services\ArticleImageService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * "Generera bild" in the editor. Returns the image to the browser, which puts it in the image field like an
 * upload: nothing is stored until the editor saves the article.
 */
class ArticleImageController extends Controller
{
    public function generate(Request $request, Superblog $superblog, ArticleImageService $images): JsonResponse
    {
        Gate::authorize('manageArticles', $superblog);

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'introduction' => ['nullable', 'string', 'max:2000'],
        ], [
            'title.required' => 'Skriv en rubrik innan du genererar en bild.',
        ]);

        // Image generation can take most of a minute.
        set_time_limit(90);

        try {
            $image = $images->generate($validated['title'], (string) ($validated['introduction'] ?? ''));
        } catch (ArticleImageException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        return response()->json([
            'image' => base64_encode($image['contents']),
            'mime_type' => $image['mime_type'],
            'filename' => 'ai-illustration.'.$image['extension'],
            'alt_text' => $image['alt_text'],
        ]);
    }
}
