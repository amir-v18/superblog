<?php

namespace App\Http\Controllers;

use App\Models\Article;
use App\Models\Media;
use App\Models\Superblog;
use App\Support\ArticlePublicationSnapshot;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ArticleMediaController extends Controller
{
    public function admin(Superblog $superblog, Article $article, ArticlePublicationSnapshot $snapshots): StreamedResponse
    {
        Gate::authorize('manageArticles', $superblog);
        $article = $superblog->articlesAndPages()->whereKey($article->getKey())->with('image')->firstOrFail();

        if ($superblog->status === 'published' && $article->status === 'published' && $article->published_snapshot) {
            $article = $snapshots->apply($article);
        }

        return $this->stream($article);
    }

    public function public(Superblog $superblog, Article $article): StreamedResponse
    {
        abort_unless($superblog->status === 'published', 404);

        // A page's image is served from the same address as an article's.
        $article = $superblog->articlesAndPages()
            ->whereKey($article->getKey())
            ->where('status', 'published')
            ->whereNotNull('published_at')
            ->whereNotNull('published_snapshot')
            ->firstOrFail();

        $imageData = $article->published_snapshot['image'] ?? null;
        if (! is_array($imageData)) {
            abort(404);
        }

        return $this->streamMedia($article, (new Media)->forceFill($imageData));
    }

    private function stream(Article $article): StreamedResponse
    {
        $media = $article->image;
        if (! $media) {
            abort(404);
        }

        return $this->streamMedia($article, $media);
    }

    private function streamMedia(Article $article, Media $media): StreamedResponse
    {
        if (! $media || ! in_array($media->mime_type, ['image/jpeg', 'image/png', 'image/webp'], true)) {
            abort(404);
        }

        $path = $media->path;
        if (! is_string($path)
            || ! str_starts_with($path, 'articles/'.$article->getKey().'/')
            || preg_match('#^articles/'.preg_quote((string) $article->getKey(), '#').'/[A-Za-z0-9_-]+\.(?:jpe?g|png|webp)$#i', $path) !== 1) {
            abort(404);
        }

        $stream = Storage::disk('article_media')->readStream($path);
        if (! is_resource($stream)) {
            abort(404);
        }

        return response()->stream(function () use ($stream): void {
            fpassthru($stream);
            fclose($stream);
        }, 200, [
            'Content-Type' => $media->mime_type,
            'Content-Disposition' => 'inline',
            'X-Content-Type-Options' => 'nosniff',
            // Visibility is rechecked for every request, including after an article is unpublished.
            'Cache-Control' => 'no-store',
        ]);
    }
}
