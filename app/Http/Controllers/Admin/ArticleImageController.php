<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\ArticleImageException;
use App\Http\Controllers\Controller;
use App\Models\Superblog;
use App\Services\ArticleImageService;
use App\Services\StockPhotoService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

/**
 * "Generera bild" and "Hitta fri bild" in the editor. Both return the image to the browser, which puts it in the
 * image field like an upload: nothing is stored until the editor saves the article.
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

    /**
     * A royalty-free photo from Pexels or Pixabay, with its credit. Searches the article's English search words
     * from the AI rewrite when there are any, otherwise the title.
     */
    public function find(Request $request, Superblog $superblog, StockPhotoService $stockPhotos): JsonResponse
    {
        Gate::authorize('manageArticles', $superblog);

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'query' => ['nullable', 'string', 'max:255'],
        ], [
            'title.required' => 'Skriv en rubrik innan du söker efter en bild.',
        ]);

        if (! filled(config('services.stock_photos.pexels.api_key')) && ! filled(config('services.stock_photos.pixabay.api_key'))) {
            return response()->json(['message' => 'Bildsökning är inte konfigurerad: API-nyckel för Pexels eller Pixabay saknas i serverns inställningar.'], 422);
        }

        $query = trim((string) ($validated['query'] ?? ''));
        $photo = $stockPhotos->find($query !== '' ? $query : $validated['title'], $query !== '' ? 'en' : 'sv', $validated['title']);
        if ($photo === null) {
            return response()->json(['message' => 'Ingen passande fri bild hittades. Prova att generera en med AI i stället.'], 422);
        }

        return response()->json([
            'image' => base64_encode($photo['contents']),
            'mime_type' => $photo['mime_type'],
            'filename' => Str::lower($photo['source_name']).'-photo.'.$photo['extension'],
            'alt_text' => $photo['alt_text'],
            'credit' => [
                'source_name' => $photo['source_name'],
                'source_url' => $photo['source_url'],
                'credit_name' => $photo['credit_name'],
                'credit_url' => $photo['credit_url'],
            ],
        ]);
    }
}
