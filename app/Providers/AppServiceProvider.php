<?php

namespace App\Providers;

use App\Contracts\ArticleRewriteProvider;
use App\Models\Superblog;
use App\Models\User;
use App\Services\AnthropicArticleRewriteProvider;
use App\Services\GeminiArticleRewriteProvider;
use App\Services\OpenAiArticleRewriteProvider;
use App\Support\ArticleRewriteTimeoutConfiguration;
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
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->app->make(ArticleRewriteTimeoutConfiguration::class)->validate();

        // {localSite} in the local-only /superblogs/{domain} routes (routes/web.php). Registered here, not in the
        // routes file, so it survives route caching.
        Route::bind('localSite', fn (string $domain): Superblog => PublicSite::forLocalDomain($domain));

        Gate::define('access-admin', fn (User $user): bool => $user->canAccessAdmin());
        Gate::define('manage-staff', fn (User $user): bool => $user->is_super_admin === true && $user->approval_status === 'approved');

        // The sidebar lists the user's magazines on every admin page, so the layout fetches them itself.
        View::composer('layouts.admin', function ($view): void {
            $user = Auth::user();
            $isAdmin = $user?->is_super_admin === true;

            // Editors open all assigned sites from Översikt; only admins need per-site sidebar links.
            $superblogs = $isAdmin
                ? Superblog::accessibleTo($user)->orderBy('name')->orderBy('id')->get(['id', 'name', 'status', 'settings'])
                : collect();

            // Same rule as the dashboard: everything that is not published counts as under construction.
            [$published, $drafts] = $superblogs->partition(fn (Superblog $superblog): bool => $superblog->status === 'published');

            // Shown as a badge on "Personal", so accounts waiting for approval are noticed without opening the page.
            $pendingStaff = $user && Gate::forUser($user)->allows('manage-staff')
                ? User::query()->where('approval_status', 'pending')->count()
                : 0;

            $view->with([
                'sidebarIsAdmin' => $isAdmin,
                'sidebarPublished' => $published,
                'sidebarDrafts' => $drafts,
                'sidebarPendingStaff' => $pendingStaff,
            ]);
        });
    }
}
