<?php

namespace App\Providers;

use App\Contracts\ArticleImageProvider;
use App\Contracts\ArticleRewriteProvider;
use App\Models\Article;
use App\Models\Media;
use App\Models\RssItem;
use App\Models\RssSource;
use App\Models\Superblog;
use App\Models\Template;
use App\Models\User;
use App\Models\Warning;
use App\Services\AnthropicArticleRewriteProvider;
use App\Services\ArticleImageService;
use App\Services\GeminiArticleImageProvider;
use App\Services\GeminiArticleRewriteProvider;
use App\Services\OpenAiArticleImageProvider;
use App\Services\OpenAiArticleRewriteProvider;
use App\Services\PexelsStockPhotoProvider;
use App\Services\PixabayStockPhotoProvider;
use App\Services\StockPhotoService;
use App\Support\ArticleRewriteTimeoutConfiguration;
use App\Support\FrontPageCache;
use App\Support\PublicSite;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(ArticleRewriteProvider::class, function ($app): ArticleRewriteProvider {
            return match (config('services.article_rewriter.provider')) {
                'openai' => $app->make(OpenAiArticleRewriteProvider::class),
                'anthropic' => $app->make(AnthropicArticleRewriteProvider::class),
                'gemini' => $app->make(GeminiArticleRewriteProvider::class),
                default => throw new \InvalidArgumentException('The configured article rewrite provider is not supported.'),
            };
        });

        // Pexels first, then Pixabay (decided 10 December 2026).
        $this->app->bind(StockPhotoService::class, fn ($app): StockPhotoService => new StockPhotoService(
            [$app->make(PexelsStockPhotoProvider::class), $app->make(PixabayStockPhotoProvider::class)],
            $app->make(ArticleImageService::class),
        ));

        $this->app->bind(ArticleImageProvider::class, function ($app): ArticleImageProvider {
            return match (config('services.article_images.provider')) {
                'openai' => $app->make(OpenAiArticleImageProvider::class),
                'gemini' => $app->make(GeminiArticleImageProvider::class),
                default => throw new \InvalidArgumentException('ARTICLE_IMAGE_PROVIDER must be openai or gemini.'),
            };
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->app->make(ArticleRewriteTimeoutConfiguration::class)->validate();

        // A change to anything the public front page shows clears that magazine's cached front pages.
        Superblog::saved(fn (Superblog $superblog) => FrontPageCache::forget($superblog->getKey()));
        Superblog::deleted(fn (Superblog $superblog) => FrontPageCache::forget($superblog->getKey()));
        Article::saved(fn (Article $article) => FrontPageCache::forget($article->superblog_id));
        Article::deleted(fn (Article $article) => FrontPageCache::forget($article->superblog_id));
        Media::saved(fn (Media $media) => FrontPageCache::forgetForArticle($media->article_id));
        Media::deleted(fn (Media $media) => FrontPageCache::forgetForArticle($media->article_id));
        RssSource::saved(fn (RssSource $source) => FrontPageCache::forget($source->superblog_id));
        RssSource::deleted(fn (RssSource $source) => FrontPageCache::forget($source->superblog_id));
        Template::saved(fn (Template $template) => Superblog::query()->where('template_id', $template->getKey())->pluck('id')->each(FrontPageCache::forget(...)));
        RssItem::deleted(fn (RssItem $item) => FrontPageCache::forget(RssSource::query()->whereKey($item->rss_source_id)->value('superblog_id')));

        // {localSite} in the local-only /superblogs/{domain} routes (routes/web.php). Registered here, not in the
        // routes file, so it survives route caching.
        Route::bind('localSite', fn (string $domain): Superblog => PublicSite::forLocalDomain($domain));

        Gate::define('access-admin', fn (User $user): bool => $user->canAccessAdmin());
        Gate::define('manage-staff', fn (User $user): bool => $user->is_super_admin === true && $user->approval_status === 'approved');

        // The sidebar lists the user's magazines on every admin page, so the layout fetches them itself.
        View::composer('layouts.admin', function ($view): void {
            $user = Auth::user();
            $isAdmin = $user?->is_super_admin === true;
            // Unapproved accounts only see Översikt, so they need neither the magazine lists nor the warning count.
            $canAccessAdmin = $user?->canAccessAdmin() === true;

            // Editors open all assigned sites from Översikt; only admins need per-site sidebar links.
            $superblogs = $isAdmin && $canAccessAdmin
                ? Superblog::accessibleTo($user)->orderBy('name')->orderBy('id')->get(['id', 'name', 'status', 'settings'])
                : collect();

            // Same rule as the dashboard: everything that is not published counts as under construction.
            [$published, $drafts] = $superblogs->partition(fn (Superblog $superblog): bool => $superblog->status === 'published');

            // Shown as a badge on "Personal", so accounts waiting for approval are noticed without opening the page.
            $pendingStaff = $user && Gate::forUser($user)->allows('manage-staff')
                ? User::query()->where('approval_status', 'pending')->count()
                : 0;

            // Open warnings the user can see; the badge turns red when any of them blocks content.
            $openWarnings = $canAccessAdmin
                ? Warning::query()->open()->visibleTo($user)
                    ->selectRaw('count(*) as total, sum(case when severity = ? then 1 else 0 end) as errors', [Warning::SEVERITY_ERROR])
                    ->first()
                : null;

            $view->with([
                'sidebarCanAccessAdmin' => $canAccessAdmin,
                'sidebarIsAdmin' => $isAdmin && $canAccessAdmin,
                'sidebarWarnings' => (int) ($openWarnings?->total ?? 0),
                'sidebarWarningErrors' => (int) ($openWarnings?->errors ?? 0),
                'sidebarPublished' => $published,
                'sidebarDrafts' => $drafts,
                'sidebarPendingStaff' => $pendingStaff,
            ]);
        });
    }
}
