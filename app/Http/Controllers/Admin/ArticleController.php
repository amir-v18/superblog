<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ArticleContentFormat;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveArticleRequest;
use App\Http\Requests\Admin\SaveArticleSelectionRequest;
use App\Models\Article;
use App\Models\ArticleLink;
use App\Models\Media;
use App\Models\RssItem;
use App\Models\RssSource;
use App\Models\Superblog;
use App\Services\ArticleRewriteDispatcher;
use App\Services\WarningRecorder;
use App\Support\ArticleContentDocument;
use App\Support\ArticleContentHtmlRenderer;
use App\Support\ArticleContentStructure;
use App\Support\ArticleDuplicator;
use App\Support\ArticleHtmlSanitizer;
use App\Support\ArticleImageProcessor;
use App\Support\ArticlePublicationPlan;
use App\Support\ArticlePublicationSnapshot;
use App\Support\ArticleSlug;
use App\Support\CustomerUrl;
use App\Support\LegacyArticleDocumentConverter;
use App\Support\SuperblogPublishingReadiness;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use JsonException;
use Throwable;

class ArticleController extends Controller
{
    /** Shortest introduction a published article may have; it is also the meta description. */
    public const MIN_INTRODUCTION_LENGTH = 50;

    public function index(Request $request): View
    {
        Gate::authorize('viewAny', Superblog::class);

        $articles = Article::query()
            ->whereHas('superblog', fn ($query) => $query->accessibleTo($request->user()))
            ->with('superblog')
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->paginate(20);

        return view('admin.articles.index', compact('articles'));
    }

    public function superblogIndex(Superblog $superblog): RedirectResponse
    {
        Gate::authorize('view', $superblog);

        return to_route('admin.superblogs.edit', [$superblog, 'flik' => 'innehall']);
    }

    public function create(Superblog $superblog, ArticleContentDocument $documents, ArticleContentHtmlRenderer $renderer): View
    {
        Gate::authorize('manageArticles', $superblog);

        $article = new Article([
            'status' => 'draft',
            'source_type' => 'manual',
            'is_selected_for_publication' => true,
            'author_name' => request()->user()->name,
        ]);
        $editorDocument = $this->oldDocument($documents) ?? [
            'version' => ArticleContentDocument::VERSION,
            'blocks' => [[
                'id' => (string) Str::uuid(),
                'type' => 'introduction',
                'runs' => [],
            ], [
                'id' => (string) Str::uuid(),
                'type' => 'heading',
                'level' => 2,
                'runs' => [],
            ], [
                'id' => (string) Str::uuid(),
                'type' => 'paragraph',
                'runs' => [],
            ]],
        ];

        return view('admin.articles.edit', [
            'superblog' => $superblog,
            'article' => $article,
            'isCreating' => true,
            'editorDocument' => $editorDocument,
            'editorBodyHtml' => $renderer->renderEditor($editorDocument, null, null),
            'legacyFallback' => false,
            'editorHtml' => '',
            'image' => null,
            'imageUrl' => null,
            'documentError' => null,
            'brandLink' => null,
            'customerLinks' => collect(),
        ]);
    }

    public function store(
        SaveArticleRequest $request,
        Superblog $superblog,
        ArticleContentDocument $documents,
        ArticleHtmlSanitizer $htmlSanitizer,
        ArticleContentStructure $contentStructure,
        ArticleImageProcessor $imageProcessor,
        ArticlePublicationSnapshot $snapshots,
    ): RedirectResponse {
        $validated = $request->validated();
        $authorName = trim((string) ($validated['author_name'] ?? '')) ?: $request->user()->name;
        $publishAfterSave = $request->boolean('publish_after_save');
        $document = $this->decodeSubmittedDocument($validated['document'], $documents, $request->hasFile('image'));
        $links = $validated['links'] ?? [];
        unset($validated['links'], $validated['document'], $validated['content']);

        $newPath = null;
        $publishedOldPath = null;
        try {
            $article = DB::transaction(function () use ($validated, $authorName, $links, $superblog, $documents, $document, $htmlSanitizer, $contentStructure, $publishAfterSave, $imageProcessor, $snapshots, &$newPath, &$publishedOldPath): Article {
                $lockedSuperblog = Superblog::query()->lockForUpdate()->findOrFail($superblog->getKey());

                $article = $lockedSuperblog->articles()->create([
                    'rss_item_id' => null,
                    'title' => $validated['title'],
                    'author_name' => $authorName,
                    'slug' => ArticleSlug::forTitle($lockedSuperblog, $validated['title']),
                    'content' => '',
                    'content_format' => ArticleContentFormat::BlocksV1,
                    'source_type' => 'manual',
                    'status' => 'draft',
                    'is_selected_for_publication' => true,
                    'published_at' => null,
                ]);

                [$document, , $newPath] = $this->syncArticleImage($article, $document, $validated, $imageProcessor);
                $this->validateImageReferences($article, $document, $documents);
                $documents->storeOn($article, $document);
                $article->save();
                $this->syncArticleLinks($article, $links);
                $this->syncCustomerLinks($article, $this->customerLinksInDocument($document));
                $this->publishAfterSaveIfRequested($article, $publishAfterSave, $htmlSanitizer, $contentStructure, $documents, $snapshots, $publishedOldPath);

                return $article;
            });
        } catch (UniqueConstraintViolationException $exception) {
            // The slug is chosen from the title just before saving, so a clash means another save raced us.
            $this->deleteUnreferencedMediaFile($newPath);
            if (! str_contains($exception->getMessage(), 'slug')) {
                throw $exception;
            }
            throw ValidationException::withMessages(['title' => 'En annan artikel sparades samtidigt med samma rubrik. Spara igen.']);
        } catch (Throwable $exception) {
            $this->deleteUnreferencedMediaFile($newPath);
            throw $exception;
        }

        $snapshots->deleteOldImageFile((int) $article->getKey(), $publishedOldPath);

        if ($publishAfterSave) {
            return to_route('admin.superblogs.edit', [$superblog, 'flik' => 'innehall'])
                ->with('status', 'Artikeln har sparats och publicerats.');
        }

        return to_route('admin.superblogs.articles.edit', [$superblog, $article])->with('status', 'Utkastet har skapats.');
    }

    public function updateSelection(
        SaveArticleSelectionRequest $request,
        Superblog $superblog,
    ): RedirectResponse {
        $visibleIds = array_map('intval', $request->validated('visible_article_ids'));
        $selectedIds = array_map('intval', $request->validated('selected_article_ids', []));

        DB::transaction(function () use ($superblog, $visibleIds, $selectedIds): void {
            $lockedSuperblog = Superblog::query()->lockForUpdate()->findOrFail($superblog->getKey());

            $notReady = $lockedSuperblog->articles()
                ->whereIn('id', $selectedIds)
                ->where('source_type', 'rss')
                ->where(fn ($query) => $query->whereNotIn('ai_status', ['not_required', 'ready'])
                    ->orWhereIn('ai_image_status', Article::AI_IMAGE_PENDING))
                ->exists();
            if ($notReady) {
                throw ValidationException::withMessages(['selected_article_ids' => 'Artiklar som fortfarande bearbetas eller har misslyckats kan inte väljas för publicering.']);
            }

            $visibleArticles = $lockedSuperblog->articles()->whereIn('id', $visibleIds);

            $visibleArticles->whereNotIn('id', $selectedIds)
                ->update(['is_selected_for_publication' => false]);

            if ($selectedIds !== []) {
                $lockedSuperblog->articles()
                    ->whereIn('id', $visibleIds)
                    ->whereIn('id', $selectedIds)
                    ->update(['is_selected_for_publication' => true]);
            }

        });

        return to_route('admin.superblogs.edit', [$superblog, 'flik' => 'publicera'])
            ->with('status', 'Urvalet har sparats. Inget har publicerats ännu. Granska ändringarna under Publicera.');
    }

    public function publishSelected(
        Superblog $superblog,
        SuperblogPublishingReadiness $publishingReadiness,
        ArticleHtmlSanitizer $htmlSanitizer,
        ArticleContentStructure $contentStructure,
        ArticleContentDocument $documents,
        ArticlePublicationPlan $publicationPlan,
        ArticlePublicationSnapshot $snapshots,
    ): RedirectResponse {
        Gate::authorize('manageArticles', $superblog);
        $canPublishSuperblog = Gate::allows('update', $superblog);

        [$published, $updated, $withdrawn, $sitePublished, $cleanup, $skippedArticles] = DB::transaction(function () use ($superblog, $publishingReadiness, $canPublishSuperblog, $htmlSanitizer, $contentStructure, $documents, $publicationPlan, $snapshots): array {
            $lockedSuperblog = Superblog::query()->lockForUpdate()->findOrFail($superblog->getKey());
            $plan = $publicationPlan->for($lockedSuperblog, $canPublishSuperblog, lock: true);

            if ($plan['publish_superblog']) {
                $publishingReadiness->validate($lockedSuperblog);
            }

            if ($plan['blocked']->isNotEmpty()) {
                throw ValidationException::withMessages(['publication' => 'Vänta tills alla valda RSS-artiklar har blivit klara innan du publicerar.']);
            }

            $articlesToPublish = $plan['to_publish']->merge($plan['to_update']);
            $publishableIds = [];
            $updatedIds = [];
            $skippedArticles = [];

            foreach ($articlesToPublish as $article) {
                try {
                    $this->ensureArticleCanBePublished($article, $htmlSanitizer, $contentStructure, $documents);
                    if ($plan['to_publish']->contains('id', $article->getKey())) {
                        $publishableIds[] = $article->getKey();
                    } else {
                        $updatedIds[] = $article->getKey();
                    }
                } catch (ValidationException $exception) {
                    $reason = collect($exception->errors())->flatten()->filter()->implode(' ');
                    $skippedArticles[] = [
                        'article' => $article,
                        'reason' => $reason !== '' ? $reason : 'Artikeln behöver granskas innan den kan publiceras.',
                    ];
                }
            }

            $validIds = [...$publishableIds, ...$updatedIds];
            $cleanup = [];
            foreach ($articlesToPublish->whereIn('id', $validIds) as $article) {
                $oldImage = $snapshots->publish($article);
                if ($oldImage) {
                    $cleanup[] = [(int) $article->getKey(), $oldImage];
                }
            }

            // Withdrawal keeps the published snapshot and first publication date for future republishing.
            foreach ($plan['to_withdraw'] as $article) {
                $article->status = 'draft';
                $article->save();
            }

            if ($plan['publish_superblog']) {
                $lockedSuperblog->update(['status' => 'published']);
            }

            return [
                count($publishableIds),
                count($updatedIds),
                $plan['to_withdraw']->count(),
                $plan['publish_superblog'],
                $cleanup,
                $skippedArticles,
            ];
        });

        foreach ($cleanup as [$articleId, $path]) {
            $snapshots->deleteOldImageFile($articleId, $path);
        }

        // What to fix goes to Varningar, one per article, so it stays visible after this page is left.
        foreach ($skippedArticles as $skipped) {
            app(WarningRecorder::class)->publicationBlocked($skipped['article'], $skipped['reason']);
        }

        if ($published + $updated + $withdrawn === 0 && ! $sitePublished && $skippedArticles === []) {
            return to_route('admin.superblogs.edit', [$superblog, 'flik' => 'publicera'])
                ->with('status', 'Allt är redan uppdaterat. Inga ändringar behövde publiceras.');
        }

        $publishedMessage = $published === 1 ? '1 artikel publicerades' : "{$published} artiklar publicerades";
        $updatedMessage = $updated === 1 ? '1 artikel uppdaterades' : "{$updated} artiklar uppdaterades";
        $withdrawnMessage = $withdrawn === 1 ? '1 artikel drogs tillbaka' : "{$withdrawn} artiklar drogs tillbaka";
        $superblogMessage = ! $canPublishSuperblog
            ? 'Magasinets status ändrades inte.'
            : ($sitePublished ? 'Magasinet publicerades.' : 'Magasinet var redan publicerat.');
        $message = "Publiceringen är klar: {$publishedMessage}, {$updatedMessage} och {$withdrawnMessage}. {$superblogMessage}";

        if ($skippedArticles !== []) {
            $count = count($skippedArticles);
            $message .= $count === 1
                ? ' 1 artikel kunde inte publiceras. Se Varningar.'
                : " {$count} artiklar kunde inte publiceras. Se Varningar.";
        }

        return to_route('admin.superblogs.edit', [$superblog, 'flik' => 'publicera'])
            ->with($skippedArticles === [] ? 'status' : 'warning', $message);
    }

    public function createFromRssItem(Superblog $superblog, RssSource $rssSource, RssItem $rssItem, ArticleHtmlSanitizer $htmlSanitizer, ArticleRewriteDispatcher $rewriteDispatcher): RedirectResponse
    {
        Gate::authorize('manageArticles', $superblog);

        try {
            [$article, $wasExisting] = DB::transaction(function () use ($superblog, $rssSource, $rssItem, $htmlSanitizer, $rewriteDispatcher): array {
                // Lock the blog to serialize slug allocation; the unique RSS-item index remains the final race guard.
                $lockedSuperblog = Superblog::query()->lockForUpdate()->findOrFail($superblog->getKey());
                $lockedSource = $lockedSuperblog->rssSources()->whereKey($rssSource->getKey())->firstOrFail();
                $lockedItem = $lockedSource->rssItems()->whereKey($rssItem->getKey())->lockForUpdate()->firstOrFail();

                $existing = $lockedItem->article()->first();

                if ($existing) {
                    abort_unless((int) $existing->superblog_id === (int) $lockedSuperblog->getKey(), 404);

                    return [$existing, true];
                }

                $sourceContent = $htmlSanitizer->sanitize($lockedItem->content ?: '');

                if (! $htmlSanitizer->hasText($sourceContent)) {
                    $sourceContent = $htmlSanitizer->sanitize($lockedItem->summary ?: '');
                }

                $article = $lockedSuperblog->articles()->create([
                    'rss_item_id' => $lockedItem->getKey(),
                    'content_format' => ArticleContentFormat::LegacyHtml,
                    'title' => $lockedItem->title,
                    'slug' => ArticleSlug::forTitle($lockedSuperblog, $lockedItem->title, fallback: 'rss-item-'.$lockedItem->getKey()),
                    'content' => $sourceContent,
                    'source_type' => 'rss',
                    'status' => 'draft',
                    'is_selected_for_publication' => false,
                ]);
                $rewriteDispatcher->queue($article);

                return [$article, false];
            });
        } catch (UniqueConstraintViolationException $exception) {
            $article = $rssItem->article()->first();

            if (! $article || (int) $article->superblog_id !== (int) $superblog->getKey()) {
                throw $exception;
            }

            $wasExisting = true;
        }

        return to_route('admin.superblogs.articles.edit', [$superblog, $article])
            ->with('status', $wasExisting ? 'Utkastet för det här RSS-inlägget finns redan.' : 'Utkastet har skapats från RSS-inlägget.');
    }

    public function retryRewrite(Superblog $superblog, Article $article, ArticleRewriteDispatcher $rewriteDispatcher): RedirectResponse
    {
        Gate::authorize('manageArticles', $superblog);

        DB::transaction(function () use ($superblog, $article, $rewriteDispatcher): void {
            $locked = $this->articleForSuperblog($superblog, $article, lock: true);
            if ($locked->source_type !== 'rss' || $locked->status === 'published' || $locked->ai_status !== 'failed') {
                abort(404);
            }
            if (! $locked->rssItem()->exists()) {
                throw ValidationException::withMessages(['ai' => 'Den ursprungliga RSS-posten finns inte längre och kan inte skrivas om igen.']);
            }

            $rewriteDispatcher->queue($locked);
        });

        return to_route('admin.superblogs.edit', [$superblog, 'flik' => 'innehall'])
            ->with('status', 'AI-omskrivningen har lagts i kön.');
    }

    public function rewriteStatuses(Superblog $superblog): JsonResponse
    {
        Gate::authorize('manageArticles', $superblog);

        $articles = $superblog->articles()
            ->where('source_type', 'rss')
            ->whereIn('ai_status', ['queued', 'processing', 'ready', 'failed'])
            ->get(['id', 'source_type', 'ai_status', 'ai_image_status', 'ai_error', 'is_selected_for_publication']);

        return response()->json([
            'articles' => $articles->map(fn (Article $article): array => [
                'id' => $article->getKey(),
                'status' => $article->aiPipelineStatus(),
                'error' => $article->ai_error,
                'selected' => $article->is_selected_for_publication,
            ])->values(),
            'has_active' => $articles->contains(fn (Article $article): bool => in_array($article->aiPipelineStatus(), ['queued', 'processing', 'image'], true)),
        ])->header('Cache-Control', 'no-store, private');
    }

    public function edit(
        Superblog $superblog,
        Article $article,
        ArticleContentDocument $documents,
        LegacyArticleDocumentConverter $legacyConverter,
        ArticleContentHtmlRenderer $renderer,
        ArticleHtmlSanitizer $htmlSanitizer,
    ): View {
        Gate::authorize('manageArticles', $superblog);
        $article = $this->articleForSuperblog($superblog, $article)->load(['articleLinks', 'image', 'rssItem']);
        $legacyContent = $this->removeLegacyEditorLabel($article->content);
        $documentError = null;
        $editorDocument = $this->oldDocument($documents);

        if ($editorDocument === null) {
            try {
                $editorDocument = $article->content_format === ArticleContentFormat::BlocksV1
                    ? $documents->readFrom($article)
                    : $legacyConverter->convert($legacyContent);
            } catch (ValidationException) {
                $documentError = 'Det sparade artikelinnehållet kunde inte öppnas på ett säkert sätt. Innehållet har inte ändrats.';
            }
        }

        if ($editorDocument !== null && $article->image) {
            $hasImageBlock = collect($editorDocument['blocks'])->contains(fn (array $block): bool => $block['type'] === 'image');
            if (! $hasImageBlock) {
                $editorDocument['blocks'][] = [
                    'id' => (string) Str::uuid(),
                    'type' => 'image',
                    'media_id' => (int) $article->image->getKey(),
                    'caption' => '',
                ];
            }
        }

        return view('admin.articles.edit', [
            'superblog' => $superblog,
            'article' => $article,
            'isCreating' => false,
            'editorDocument' => $editorDocument,
            'editorBodyHtml' => $editorDocument !== null
                ? $renderer->renderEditor($editorDocument, $article->image, $article->image ? route('admin.superblogs.articles.image', [$superblog, $article]) : null, $article->articleLinks)
                : '',
            'legacyFallback' => $editorDocument === null && $documentError === null && $article->content_format === ArticleContentFormat::LegacyHtml,
            'editorHtml' => $htmlSanitizer->sanitize($this->removeLegacyEditorLabel((string) old('content', $legacyContent))),
            'image' => $article->image,
            'imageUrl' => $article->image ? route('admin.superblogs.articles.image', [$superblog, $article]) : null,
            'documentError' => $documentError,
            'brandLink' => old('links.brand') ? (object) old('links.brand') : $article->articleLinks->firstWhere('type', 'brand'),
            // Shown as a list under Kundlänkar; app.js keeps it in step with the links in the text while editing.
            'customerLinks' => $article->articleLinks->filter(fn (ArticleLink $link): bool => in_array($link->type, ['product', 'service'], true))->values(),
        ]);
    }

    public function destroy(Request $request, Superblog $superblog, Article $article): RedirectResponse|JsonResponse
    {
        Gate::authorize('manageArticles', $superblog);

        [$sectionKey, $currentPage, $mediaPath] = DB::transaction(function () use ($request, $superblog, $article): array {
            $lockedSuperblog = Superblog::query()->lockForUpdate()->findOrFail($superblog->getKey());
            $lockedArticle = $this->articleForSuperblog($lockedSuperblog, $article, lock: true)->load('image');
            $sectionKey = match ($lockedArticle->source_type) {
                'manual' => 'manual',
                'rss' => 'rss',
                default => abort(404),
            };

            // Foreign-key cascades remove this article's child rows, but leave its RSS source item and files alone.
            $mediaPath = $lockedArticle->image?->path;
            $lockedArticle->delete();

            $pageName = $sectionKey.'_page';
            $lastPage = max(1, (int) ceil($lockedSuperblog->articles()->where('source_type', $sectionKey)->count() / 5));
            $requestedPage = max(1, (int) $request->query($pageName, 1));

            return [$sectionKey, min($requestedPage, $lastPage), $mediaPath];
        });

        $this->deleteUnreferencedMediaFile($mediaPath);

        $message = 'Artikeln har tagits bort permanent.';

        if ($request->expectsJson()) {
            return response()->json([
                'message' => $message,
                'sectionKey' => $sectionKey,
                'currentPage' => $currentPage,
                'superblogId' => $superblog->getKey(),
            ]);
        }

        return to_route('admin.superblogs.edit', [
            $superblog,
            'flik' => 'innehall',
            'manual_page' => $sectionKey === 'manual' ? $currentPage : $request->query('manual_page', 1),
            'rss_page' => $sectionKey === 'rss' ? $currentPage : $request->query('rss_page', 1),
        ])->with('status', $message);
    }

    public function publish(
        Superblog $superblog,
        Article $article,
        ArticleHtmlSanitizer $htmlSanitizer,
        ArticleContentStructure $contentStructure,
        ArticleContentDocument $documents,
        ArticlePublicationSnapshot $snapshots,
    ): RedirectResponse {
        Gate::authorize('manageArticles', $superblog);

        $oldImagePath = DB::transaction(function () use ($superblog, $article, $htmlSanitizer, $contentStructure, $documents, $snapshots): ?string {
            $article = $this->articleForSuperblog($superblog, $article, lock: true);

            if ($article->status !== 'draft') {
                throw ValidationException::withMessages(['status' => 'Endast utkast kan publiceras.']);
            }

            $this->ensureArticleCanBePublished($article, $htmlSanitizer, $contentStructure, $documents);

            return $snapshots->publish($article);
        });

        $snapshots->deleteOldImageFile((int) $article->getKey(), $oldImagePath);

        return to_route('admin.superblogs.edit', [$superblog, 'flik' => 'innehall'])
            ->with('status', 'Artikeln har publicerats.');
    }

    public function update(
        SaveArticleRequest $request,
        Superblog $superblog,
        Article $article,
        ArticleContentDocument $documents,
        LegacyArticleDocumentConverter $legacyConverter,
        ArticleHtmlSanitizer $htmlSanitizer,
        ArticleContentStructure $contentStructure,
        ArticleImageProcessor $imageProcessor,
        ArticlePublicationSnapshot $snapshots,
    ): RedirectResponse {
        $validated = $request->validated();
        $publishAfterSave = $request->boolean('publish_after_save');
        $links = $validated['links'] ?? null;
        unset($validated['links'], $validated['document'], $validated['content']);

        $newPath = null;
        $oldPath = null;
        $publishedOldPath = null;
        try {
            $article = DB::transaction(function () use ($request, $validated, $links, $superblog, $article, $documents, $legacyConverter, $htmlSanitizer, $contentStructure, $publishAfterSave, $imageProcessor, $snapshots, &$newPath, &$oldPath, &$publishedOldPath): Article {
                $article = $this->articleForSuperblog($superblog, $article, lock: true)->load('image');
                abort_unless(in_array($article->status, ['draft', 'published'], true), 404);

                $wasPublished = $article->status === 'published';
                $previousContent = $article->content;
                $previousFormat = $article->content_format;
                $previousTitle = $article->title;
                $previousDocumentFingerprint = null;
                if ($previousFormat === ArticleContentFormat::BlocksV1) {
                    $previousDocumentFingerprint = $this->documentFingerprint($documents->readFrom($article) ?? []);
                } else {
                    $previousDocument = $legacyConverter->convert($this->removeLegacyEditorLabel($article->content));
                    if ($previousDocument !== null && $article->image) {
                        $previousDocument['blocks'][] = [
                            'id' => (string) Str::uuid(),
                            'type' => 'image',
                            'media_id' => (int) $article->image->getKey(),
                            'caption' => '',
                        ];
                    }
                    if ($previousDocument !== null) {
                        $previousDocumentFingerprint = $this->documentFingerprint($previousDocument);
                    }
                }
                $imageChanged = false;

                if (isset($request->validated()['document'])) {
                    $document = $this->decodeSubmittedDocument($request->validated('document'), $documents, $request->hasFile('image'));
                    [$document, $imageChanged, $newPath, $oldPath] = $this->syncArticleImage($article, $document, $request->validated(), $imageProcessor);
                    $this->validateImageReferences($article, $document, $documents);
                    $documents->storeOn($article, $document);
                    $customerLinks = $this->customerLinksInDocument($document);
                } else {
                    if ($article->content_format !== ArticleContentFormat::LegacyHtml) {
                        throw ValidationException::withMessages(['document' => 'Artikeln måste sparas med det strukturerade innehållet från redigeraren. Ladda om sidan och försök igen.']);
                    }

                    $safeContent = $htmlSanitizer->sanitize($this->removeLegacyEditorLabel((string) $request->validated('content')));
                    $this->ensureSanitizedContentHasText($safeContent, $htmlSanitizer);
                    $document = $legacyConverter->convert($safeContent);

                    if ($document !== null) {
                        if ($article->image && ! collect($document['blocks'])->contains(fn (array $block): bool => $block['type'] === 'image')) {
                            $document['blocks'][] = [
                                'id' => (string) Str::uuid(),
                                'type' => 'image',
                                'media_id' => (int) $article->image->getKey(),
                                'caption' => '',
                            ];
                        }
                        [$document, $imageChanged, $newPath, $oldPath] = $this->syncArticleImage($article, $document, $request->validated(), $imageProcessor);
                        $this->validateImageReferences($article, $document, $documents);
                        $documents->storeOn($article, $document);
                        $customerLinks = $this->customerLinksInDocument($document);
                    } else {
                        $article->content = $safeContent;
                        $customerLinks = $this->customerLinksInHtml($safeContent);
                        [$imageChanged, $newPath, $oldPath] = $this->syncLegacyArticleImage($article, $request->validated(), $imageProcessor);
                    }
                }

                // The URL always follows the title; a changed URL goes live with the next publication.
                $article->fill(['title' => $validated['title'], 'slug' => ArticleSlug::forTitle($superblog, $validated['title'], $article)]);
                if (array_key_exists('author_name', $validated)) {
                    $article->author_name = $validated['author_name'];
                }
                if ($links !== null) {
                    $this->syncArticleLinks($article, $links);
                }
                $this->syncCustomerLinks($article, $customerLinks);

                $article->save();
                $this->publishAfterSaveIfRequested($article, $publishAfterSave, $htmlSanitizer, $contentStructure, $documents, $snapshots, $publishedOldPath);

                return $article;
            });
        } catch (UniqueConstraintViolationException $exception) {
            $this->deleteUnreferencedMediaFile($newPath);
            if (! str_contains($exception->getMessage(), 'slug')) {
                throw $exception;
            }
            throw ValidationException::withMessages(['title' => 'En annan artikel sparades samtidigt med samma rubrik. Spara igen.']);
        } catch (Throwable $exception) {
            $this->deleteUnreferencedMediaFile($newPath);
            throw $exception;
        }

        $snapshots->deleteOldImageFile((int) $article->getKey(), $oldPath);
        $snapshots->deleteOldImageFile((int) $article->getKey(), $publishedOldPath);

        if ($publishAfterSave) {
            return to_route('admin.superblogs.edit', [$superblog, 'flik' => 'innehall'])
                ->with('status', 'Artikeln har sparats och publicerats.');
        }

        return to_route('admin.superblogs.articles.edit', [$superblog, $article])->with('status', $article->status === 'published'
            ? 'Ändringarna har sparats. Den publicerade versionen ändras först när du publicerar.'
            : 'Artikeln har sparats.');
    }

    private function publishAfterSaveIfRequested(
        Article $article,
        bool $publishAfterSave,
        ArticleHtmlSanitizer $htmlSanitizer,
        ArticleContentStructure $contentStructure,
        ArticleContentDocument $documents,
        ArticlePublicationSnapshot $snapshots,
        ?string &$oldImagePath,
    ): void {
        if (! $publishAfterSave) {
            return;
        }

        if (! in_array($article->status, ['draft', 'published'], true)) {
            throw ValidationException::withMessages(['status' => 'Artikeln kan inte publiceras i sitt nuvarande läge.']);
        }

        // The save just above may have added, replaced or removed the image and links; the relations loaded
        // when the request began are stale, and the snapshot must match the saved body.
        $article->load(['image', 'articleLinks']);
        $this->ensureArticleCanBePublished($article, $htmlSanitizer, $contentStructure, $documents);
        $oldImagePath = $snapshots->publish($article);
    }

    private function ensureSanitizedContentHasText(string $content, ArticleHtmlSanitizer $htmlSanitizer): void
    {
        if (! $htmlSanitizer->hasText($content)) {
            throw ValidationException::withMessages(['content' => 'Artikeltexten måste innehålla läsbar text.']);
        }
    }

    private function ensureValidContentStructure(Article $article, string $content, ArticleContentStructure $contentStructure): void
    {
        $message = $contentStructure->error($content);

        if ($message !== null) {
            throw ValidationException::withMessages(['content' => 'Artikel ”'.$article->title.'”: '.$message]);
        }
    }

    /** Copy the saved version into a new manual draft and open it in the editor. */
    public function duplicate(Superblog $superblog, Article $article, ArticleDuplicator $duplicator): RedirectResponse
    {
        Gate::authorize('manageArticles', $superblog);
        $article = $this->articleForSuperblog($superblog, $article);

        $copy = $duplicator->duplicate($article);

        return to_route('admin.superblogs.articles.edit', [$superblog, $copy])
            ->with('status', 'Kopian har skapats som ett utkast. Ändra den och spara.');
    }

    private function ensureArticleCanBePublished(
        Article $article,
        ArticleHtmlSanitizer $htmlSanitizer,
        ArticleContentStructure $contentStructure,
        ArticleContentDocument $documents,
    ): void {
        if ($article->source_type === 'rss' && ! in_array($article->ai_status, ['not_required', 'ready'], true)) {
            throw ValidationException::withMessages(['ai' => 'Artikeln kan inte publiceras innan AI-omskrivningen är klar.']);
        }

        // An image the editor added in this same save replaces the pending automatic one.
        if ($article->aiPipelineStatus() === 'image' && ! $article->image()->exists()) {
            throw ValidationException::withMessages(['ai' => 'AI-bilden skapas fortfarande. Vänta en stund och försök igen.']);
        }

        if ($article->content_format === ArticleContentFormat::BlocksV1) {
            $document = $documents->readFrom($article);
            $this->validateImageReferences($article, $document ?? [], $documents);
            $this->ensureIntroductionIsLongEnough(app(ArticleContentHtmlRenderer::class)->introductionText($document ?? []));
            $this->ensureCustomerLinksArePresent($article, $this->documentHrefs($document ?? []));

            return;
        }

        $safeContent = $htmlSanitizer->sanitize($article->content);
        $this->ensureSanitizedContentHasText($safeContent, $htmlSanitizer);
        $this->ensureValidContentStructure($article, $safeContent, $contentStructure);
        $this->ensureIntroductionIsLongEnough($htmlSanitizer->firstParagraphText($safeContent));
        preg_match_all('/<a\b[^>]*\bhref\s*=\s*(["\'])(.*?)\1/i', $safeContent, $matches);
        $this->ensureCustomerLinksArePresent($article, array_map(fn (string $href): string => html_entity_decode($href, ENT_QUOTES | ENT_HTML5, 'UTF-8'), $matches[2]));
    }

    /**
     * Manual articles are customer content: they need a brand link (Källor) and a product/service link placed in
     * the text before they go live (decided 4 December 2026). Checked on every path that takes an article live.
     * An article that is already live may be updated without them, for example after a customer's links were
     * removed: it stays published until someone withdraws it (decided 7 December 2026).
     *
     * @param  list<string>  $bodyHrefs
     */
    private function ensureCustomerLinksArePresent(Article $article, array $bodyHrefs): void
    {
        if ($article->source_type !== 'manual' || $article->status === 'published') {
            return;
        }

        $links = $article->articleLinks()->get();
        $filled = fn ($link): bool => $link && trim((string) $link->url) !== '' && trim((string) $link->anchor_text) !== '';
        $errors = [];

        // At least one customer link must be in the text; an article may have several.
        $inText = $links->filter(fn ($link): bool => in_array($link->type, ['product', 'service'], true) && $filled($link))
            ->contains(fn ($link): bool => collect($bodyHrefs)->contains(fn ($href): bool => CustomerUrl::same((string) $href, (string) $link->url)));
        if (! $inText) {
            $errors['links.product.url'] = 'Lägg till minst en kundlänk i texten innan artikeln publiceras: markera text och välj ”Infoga länk”.';
        }

        if (! $filled($links->firstWhere('type', 'brand'))) {
            $errors['links.brand.url'] = 'Ange varumärkets webbadress och länktext under Kundlänkar innan artikeln publiceras.';
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /**
     * @param  array{version?: int, blocks?: list<array<string, mixed>>}  $document
     * @return list<string>
     */
    private function documentHrefs(array $document): array
    {
        $hrefs = [];
        foreach ($document['blocks'] ?? [] as $block) {
            $runs = $block['runs'] ?? [];
            foreach ($block['items'] ?? [] as $item) {
                $runs = [...$runs, ...($item['runs'] ?? [])];
            }
            foreach ($runs as $run) {
                if (isset($run['href'])) {
                    $hrefs[] = (string) $run['href'];
                }
            }
        }

        return $hrefs;
    }

    /**
     * The introduction becomes the meta description and the card teaser, so a published article needs a real one
     * (decided 3 December 2026). Checked on every publication path, including updates of live articles.
     */
    private function ensureIntroductionIsLongEnough(string $introduction): void
    {
        $length = mb_strlen(trim(preg_replace('/\s+/u', ' ', $introduction) ?? ''));

        if ($length < self::MIN_INTRODUCTION_LENGTH) {
            throw ValidationException::withMessages(['introduction' => 'Inledningen måste vara minst '.self::MIN_INTRODUCTION_LENGTH." tecken innan artikeln publiceras (nu {$length})."]);
        }
    }

    /** @return array{version: int, blocks: list<array<string, mixed>>} */
    private function decodeSubmittedDocument(string $json, ArticleContentDocument $documents, bool $hasUpload = false): array
    {
        try {
            $raw = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw ValidationException::withMessages(['document' => 'Redigeraren skickade ett ogiltigt artikelinnehåll. Ladda om sidan och försök igen.']);
        }

        // A new inline image has no database ID until the upload is stored in this request.
        if ($hasUpload && is_array($raw['blocks'] ?? null)) {
            foreach ($raw['blocks'] as &$block) {
                if (($block['type'] ?? null) === 'image' && ($block['media_id'] ?? null) === 0) {
                    $block['media_id'] = PHP_INT_MAX;
                }
            }
            unset($block);
        }

        return $documents->validate($this->withoutEmptyListItems($raw));
    }

    /** @return array{version: int, blocks: list<array<string, mixed>>}|null */
    private function oldDocument(ArticleContentDocument $documents): ?array
    {
        $old = old('document');
        if (! is_string($old) || $old === '') {
            return null;
        }

        try {
            $raw = json_decode($old, true, flags: JSON_THROW_ON_ERROR);
            if (is_array($raw) && is_array($raw['blocks'] ?? null)) {
                // Browsers cannot restore an uploaded file after validation redirects; keep the text and
                // remove only its unsaved image placeholder so the editor can be submitted again.
                $raw['blocks'] = array_values(array_filter(
                    $raw['blocks'],
                    fn (mixed $block): bool => ! (is_array($block)
                        && ($block['type'] ?? null) === 'image'
                        && ($block['media_id'] ?? null) === 0),
                ));
                $raw = $this->withoutEmptyListItems($raw);
            }

            return $documents->validate($raw);
        } catch (JsonException|ValidationException) {
            return null;
        }
    }

    /** Omit blank list entries rather than rejecting and losing the rest of the editor document. */
    private function withoutEmptyListItems(mixed $document): mixed
    {
        if (! is_array($document) || ! is_array($document['blocks'] ?? null)) {
            return $document;
        }

        $document['blocks'] = array_values(array_filter(array_map(function (mixed $block): mixed {
            if (! is_array($block) || ($block['type'] ?? null) !== 'list' || ! is_array($block['items'] ?? null)) {
                return $block;
            }

            $block['items'] = array_values(array_filter($block['items'], function (mixed $item): bool {
                if (! is_array($item)
                    || count($item) !== 2
                    || ! array_key_exists('id', $item)
                    || ! is_array($item['runs'] ?? null)
                    || ! array_is_list($item['runs'])) {
                    return true;
                }

                foreach ($item['runs'] as $run) {
                    if (! is_array($run)
                        || ! array_key_exists('text', $run)
                        || ! is_string($run['text'])
                        || array_diff(array_keys($run), ['text', 'marks', 'size', 'href']) !== []) {
                        return true;
                    }

                    $hasText = preg_match('/\S/u', $run['text']);
                    if ($hasText === false || $hasText === 1) {
                        return true;
                    }
                }

                return false;
            }));

            return $block['items'] === [] ? null : $block;
        }, $document['blocks']), static fn (mixed $block): bool => $block !== null));

        return $document;
    }

    /**
     * Upload or remove the article's single image and synchronize its block reference.
     *
     * @param  array{version: int, blocks: list<array<string, mixed>>}  $document
     * @param  array<string, mixed>  $input
     * @return array{0: array{version: int, blocks: list<array<string, mixed>>}, 1: bool, 2: ?string, 3: ?string}
     */
    private function syncArticleImage(Article $article, array $document, array $input, ArticleImageProcessor $imageProcessor): array
    {
        $media = $article->image()->lockForUpdate()->first();
        $oldPath = null;
        $newPath = null;
        $changed = false;
        $file = $input['image'] ?? null;
        $remove = (bool) ($input['remove_image'] ?? false);
        $imageIndexes = [];
        foreach ($document['blocks'] as $index => $block) {
            if ($block['type'] === 'image') {
                $imageIndexes[] = $index;
            }
        }

        if ($remove && ! $file) {
            if ($media) {
                $oldPath = $media->path;
                $media->delete();
                $changed = true;
            }
            $document['blocks'] = array_values(array_filter($document['blocks'], fn (array $block): bool => $block['type'] !== 'image'));

            return [$document, $changed, null, $oldPath];
        }

        if ($file) {
            $oldPath = $media?->path;
            [$newPath, $processedImage] = $this->storeProcessedImage($article, $file, $imageProcessor);

            $decorative = (bool) ($input['image_decorative'] ?? false);
            $altText = $decorative ? '' : trim((string) ($input['image_alt_text'] ?? ''));
            $attributes = [
                'path' => $newPath,
                'filename' => mb_substr(basename((string) $file->getClientOriginalName()), 0, 255),
                'mime_type' => $processedImage['mime_type'],
                'alt_text' => $altText,
                // Set by the editor's "Generera bild"; a file the user picks clears it.
                'ai_generated' => (bool) ($input['image_ai_generated'] ?? false),
            ];

            try {
                if ($media) {
                    $media->update($attributes);
                } else {
                    $media = $article->image()->create($attributes);
                }

                if ($imageIndexes === []) {
                    // A new image goes right under the introduction (the first block), like in the editor.
                    $position = ($document['blocks'][0]['type'] ?? null) === 'introduction' ? 1 : count($document['blocks']);
                    array_splice($document['blocks'], $position, 0, [[
                        'id' => (string) Str::uuid(),
                        'type' => 'image',
                        'media_id' => (int) $media->getKey(),
                        'caption' => '',
                    ]]);
                } else {
                    $document['blocks'][$imageIndexes[0]]['media_id'] = (int) $media->getKey();
                }
            } catch (Throwable $exception) {
                try {
                    Storage::disk('article_media')->delete($newPath);
                } catch (Throwable $cleanupException) {
                    report($cleanupException);
                }
                throw $exception;
            }
            $changed = true;

            return [$document, $changed, $newPath, $oldPath];
        }

        if ($media) {
            if ($imageIndexes === [] || (int) $document['blocks'][$imageIndexes[0]]['media_id'] !== (int) $media->getKey()) {
                throw ValidationException::withMessages(['document' => 'Använd bildkontrollerna för att ta bort eller byta den befintliga bilden.']);
            }

            if (array_key_exists('image_alt_text', $input)) {
                $altText = (bool) ($input['image_decorative'] ?? false) ? '' : trim((string) $input['image_alt_text']);
                if ($media->alt_text !== $altText) {
                    $media->alt_text = $altText;
                    $media->save();
                    $changed = true;
                }
            }
        } elseif ($imageIndexes !== []) {
            throw ValidationException::withMessages(['document' => 'Den valda bilden tillhör inte den här artikeln.']);
        }

        return [$document, $changed, $newPath, $oldPath];
    }

    /** @param array<string, mixed> $input
     * @return array{0: bool, 1: ?string, 2: ?string}
     */
    private function syncLegacyArticleImage(Article $article, array $input, ArticleImageProcessor $imageProcessor): array
    {
        $media = $article->image()->lockForUpdate()->first();
        $oldPath = null;
        $newPath = null;
        $changed = false;

        if ((bool) ($input['remove_image'] ?? false) && ! isset($input['image'])) {
            if ($media) {
                $oldPath = $media->path;
                $media->delete();
                $changed = true;
            }

            return [$changed, null, $oldPath];
        }

        if (isset($input['image'])) {
            $file = $input['image'];
            $oldPath = $media?->path;
            [$newPath, $processedImage] = $this->storeProcessedImage($article, $file, $imageProcessor);

            $attributes = [
                'path' => $newPath,
                'filename' => mb_substr(basename((string) $file->getClientOriginalName()), 0, 255),
                'mime_type' => $processedImage['mime_type'],
                'alt_text' => (bool) ($input['image_decorative'] ?? false) ? '' : trim((string) ($input['image_alt_text'] ?? '')),
                'ai_generated' => (bool) ($input['image_ai_generated'] ?? false),
            ];
            try {
                $media ? $media->update($attributes) : $article->image()->create($attributes);
            } catch (Throwable $exception) {
                try {
                    Storage::disk('article_media')->delete($newPath);
                } catch (Throwable $cleanupException) {
                    report($cleanupException);
                }
                throw $exception;
            }
            $changed = true;
        } elseif ($media && array_key_exists('image_alt_text', $input)) {
            $altText = (bool) ($input['image_decorative'] ?? false) ? '' : trim((string) $input['image_alt_text']);
            if ($media->alt_text !== $altText) {
                $media->alt_text = $altText;
                $media->save();
                $changed = true;
            }
        }

        return [$changed, $newPath, $oldPath];
    }

    /** @return array{0: string, 1: array{contents: string, extension: string, mime_type: string}} */
    private function storeProcessedImage(Article $article, UploadedFile $file, ArticleImageProcessor $imageProcessor): array
    {
        $processed = $imageProcessor->process($file);
        $path = 'articles/'.$article->getKey().'/'.Str::uuid().'.'.$processed['extension'];
        if (! Storage::disk('article_media')->put($path, $processed['contents'])) {
            throw ValidationException::withMessages(['image' => 'Bilden kunde inte sparas. Försök igen.']);
        }

        return [$path, $processed];
    }

    /** @param array{version: int, blocks: list<array<string, mixed>>} $document */
    private function validateImageReferences(Article $article, array $document, ArticleContentDocument $documents): void
    {
        foreach ($documents->validate($document)['blocks'] as $block) {
            if ($block['type'] === 'image'
                && ! $article->image()->whereKey($block['media_id'])->exists()) {
                throw ValidationException::withMessages(['document' => 'Bilden måste tillhöra den här artikeln.']);
            }
        }
    }

    private function deleteUnreferencedMediaFile(?string $path): void
    {
        if ($path !== null && ! Media::query()->where('path', $path)->exists()) {
            Storage::disk('article_media')->delete($path);
        }
    }

    private function removeLegacyEditorLabel(string $html): string
    {
        $document = new \DOMDocument('1.0', 'UTF-8');
        $previousErrorMode = libxml_use_internal_errors(true);

        try {
            $loaded = $document->loadHTML(
                '<!DOCTYPE html><html><head><meta charset="UTF-8"></head><body><div id="article-root">'.$html.'</div></body></html>',
                LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING,
            );
            $root = $loaded ? $document->getElementById('article-root') : null;
            if (! $root instanceof \DOMElement) {
                return $html;
            }

            foreach (iterator_to_array($root->getElementsByTagName('p')) as $paragraph) {
                $classes = preg_split('/\s+/', trim($paragraph->getAttribute('class'))) ?: [];
                if (in_array('text-xs', $classes, true)
                    && in_array('text-studio-muted', $classes, true)
                    && trim(preg_replace('/\s+/u', ' ', $paragraph->textContent) ?? '') === 'Artikeltext *') {
                    $paragraph->parentNode?->removeChild($paragraph);
                }
            }

            $clean = '';
            foreach ($root->childNodes as $child) {
                $clean .= $document->saveHTML($child) ?: '';
            }

            return $clean;
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previousErrorMode);
        }
    }

    /**
     * Compare reader-visible document content while ignoring generated block and list-item IDs.
     * Legacy conversion creates fresh IDs on each edit, so including IDs would falsely mark an
     * unchanged article as modified the first time it is saved in the structured editor.
     *
     * @param  array{version: int, blocks: list<array<string, mixed>>}  $document
     */
    private function documentFingerprint(array $document): string
    {
        foreach ($document['blocks'] as &$block) {
            unset($block['id']);
            if (isset($block['items']) && is_array($block['items'])) {
                foreach ($block['items'] as &$item) {
                    unset($item['id']);
                }
                unset($item);
            }
        }
        unset($block);

        return json_encode($document, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    /** @param array<string, array{url?: ?string, anchor_text?: ?string}> $links  the brand link fields (Källor) */
    private function syncArticleLinks(Article $article, array $links): bool
    {
        if (! array_key_exists('brand', $links)) {
            return false;
        }

        $url = trim((string) ($links['brand']['url'] ?? ''));
        $anchorText = trim((string) ($links['brand']['anchor_text'] ?? ''));
        $existing = $article->articleLinks()->where('type', 'brand')->first();

        if ($url === '' && $anchorText === '') {
            $existing?->delete();

            return $existing !== null;
        }

        if (! $existing) {
            $article->articleLinks()->create(['type' => 'brand', 'url' => $url, 'anchor_text' => $anchorText]);

            return true;
        }

        if ($existing->url !== $url || $existing->anchor_text !== $anchorText) {
            $existing->update(['url' => $url, 'anchor_text' => $anchorText]);

            return true;
        }

        return false;
    }

    /**
     * Every web link in the article text is a customer link (decided 9 December 2026): the editor has one "Infoga
     * länk", and an article may hold several. The saved text is the source of truth, so the product ArticleLinks are
     * kept equal to its links: one per distinct address and link text, in reading order.
     *
     * @param  list<array{url: string, anchor_text: string}>  $customerLinks
     */
    private function syncCustomerLinks(Article $article, array $customerLinks): void
    {
        $key = fn (string $url, string $anchorText): string => $url."\n".$anchorText;
        $wanted = collect($customerLinks)->keyBy(fn (array $link): string => $key($link['url'], $link['anchor_text']));
        $existing = $article->articleLinks()->whereIn('type', ['product', 'service'])->orderBy('id')->get();

        foreach ($existing as $link) {
            $linkKey = $key((string) $link->url, (string) $link->anchor_text);
            if ($wanted->has($linkKey)) {
                $wanted->forget($linkKey);
            } else {
                $link->delete();
            }
        }

        foreach ($wanted as $link) {
            $article->articleLinks()->create(['type' => 'product', ...$link]);
        }
    }

    /**
     * Links in a block document: neighbouring runs with the same address are one link (formatting splits runs).
     *
     * @param  array{blocks?: list<array<string, mixed>>}  $document
     * @return list<array{url: string, anchor_text: string}>
     */
    private function customerLinksInDocument(array $document): array
    {
        $links = [];
        foreach ($document['blocks'] ?? [] as $block) {
            $runLists = isset($block['runs']) ? [$block['runs']] : array_map(fn (array $item): array => $item['runs'] ?? [], $block['items'] ?? []);
            foreach ($runLists as $runs) {
                $current = null;
                foreach ([...$runs, ['text' => '']] as $run) {
                    $href = isset($run['href']) ? (string) $run['href'] : null;
                    if ($current !== null && $href === $current['url']) {
                        $current['anchor_text'] .= (string) $run['text'];

                        continue;
                    }
                    if ($current !== null) {
                        $links[] = $current;
                    }
                    $current = $href !== null ? ['url' => $href, 'anchor_text' => (string) $run['text']] : null;
                }
            }
        }

        return $this->validCustomerLinks($links);
    }

    /** @return list<array{url: string, anchor_text: string}> links in sanitized legacy HTML */
    private function customerLinksInHtml(string $html): array
    {
        preg_match_all('/<a\b[^>]*\bhref\s*=\s*(["\'])(.*?)\1[^>]*>(.*?)<\/a>/is', $html, $matches, PREG_SET_ORDER);

        return $this->validCustomerLinks(array_map(fn (array $match): array => [
            'url' => html_entity_decode($match[2], ENT_QUOTES | ENT_HTML5, 'UTF-8'),
            'anchor_text' => html_entity_decode(strip_tags($match[3]), ENT_QUOTES | ENT_HTML5, 'UTF-8'),
        ], $matches));
    }

    /**
     * Only web addresses are customer links (mailto: and relative links in older articles stay plain links).
     *
     * @param  list<array{url: string, anchor_text: string}>  $links
     * @return list<array{url: string, anchor_text: string}>
     */
    private function validCustomerLinks(array $links): array
    {
        $valid = [];
        foreach ($links as $link) {
            $url = trim($link['url']);
            $anchorText = trim(preg_replace('/\s+/u', ' ', $link['anchor_text']) ?? '');
            if (! preg_match('#^https?://#i', $url) || $anchorText === '') {
                continue;
            }
            if (mb_strlen($anchorText) > 255 || mb_strlen($url) > 2048) {
                throw ValidationException::withMessages(['content' => 'En länk i texten är för lång: länktexten får ha högst 255 tecken och adressen högst 2 048.']);
            }
            $valid[] = ['url' => $url, 'anchor_text' => $anchorText];
        }

        return $valid;
    }

    private function articleForSuperblog(Superblog $superblog, Article $article, bool $lock = false): Article
    {
        $query = $superblog->articles()->with('rssItem.rssSource')->whereKey($article->getKey());

        if ($lock) {
            $query->lockForUpdate();
        }

        $article = $query->firstOrFail();

        if ($article->rss_item_id !== null) {
            abort_unless((int) $article->rssItem?->rssSource?->superblog_id === (int) $superblog->getKey(), 404);
        }

        return $article;
    }
}
