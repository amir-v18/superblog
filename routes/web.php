<?php

use App\Http\Controllers\Admin\ArticleController;
use App\Http\Controllers\Admin\ArticleImageController;
use App\Http\Controllers\Admin\BacklinkRemovalController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\MagazinePageController;
use App\Http\Controllers\Admin\RssSourceController;
use App\Http\Controllers\Admin\StaffController;
use App\Http\Controllers\Admin\SuperblogAutomationController;
use App\Http\Controllers\Admin\SuperblogController;
use App\Http\Controllers\Admin\SuperblogPreviewController;
use App\Http\Controllers\Admin\SuperblogThemeController;
use App\Http\Controllers\Admin\TemplateController;
use App\Http\Controllers\Admin\WarningController;
use App\Http\Controllers\ArticleMediaController;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\GoogleAuthenticationController;
use App\Http\Controllers\PublicArticleController;
use App\Http\Controllers\PublicPageController;
use App\Http\Controllers\PublicSearchController;
use App\Http\Controllers\PublicSeoController;
use App\Http\Controllers\PublicSuperblogController;
use App\Http\Controllers\StudioModeController;
use App\Http\Middleware\AllowPasswordLoginInDevelopment;
use App\Support\DemoArticle;
use App\Support\MagazinePages;
use App\Support\PublicSite;
use App\Support\Theme;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

// The central host (config app.central_host, primarily www.pressverket.se) serves the admin and login only.
// Its routes are registered first, so they win for that host; every other host falls through to the magazine
// routes at the end of this file.
Route::domain(PublicSite::centralHost())->group(function () {
    Route::get('/', [AuthenticatedSessionController::class, 'create'])->middleware('guest');
    // The admin host is never indexed.
    Route::get('robots.txt', [PublicSeoController::class, 'centralRobots'])->name('central.robots');

    // Local development only: real magazine domains do not point to DDEV, so a magazine can still be viewed at
    // /superblogs/{domain}, e.g. /superblogs/dagensbudbarare.se (a saved www. is left out). The full domain, not
    // the slug, because it is unique and names the real site. Never registered in production, where these URLs give 404.
    if (app()->environment('local')) {
        Route::prefix('superblogs/{localSite}')->where(['localSite' => '[^/]+'])->name('local.superblogs.')->scopeBindings()->group(function () {
            Route::get('/', PublicSuperblogController::class)->name('show');
            Route::get('sitemap.xml', [PublicSeoController::class, 'sitemap'])->name('sitemap');
            Route::get('articles/{article:published_slug}', [PublicArticleController::class, 'show'])->name('articles.show');
            Route::get('articles/{article:published_slug}/image', [ArticleMediaController::class, 'public'])->name('articles.image');
            Route::get('sok', [PublicSearchController::class, 'show'])->middleware('throttle:60,1')->name('search');
            Route::get('{page}', [PublicPageController::class, 'show'])->where('page', MagazinePages::ROUTE_PATTERN)->name('pages.show');
        });
    }

    // Demo page for previewing the public layout; only registered locally so it is never public or indexed.
    if (app()->environment('local')) {
        Route::view('/demo/layout', 'demo.layout')->name('demo.layout');

        Route::get('/demo/news', function (Request $request) {
            $theme = in_array($request->query('theme'), Theme::NAMES, true)
                ? $request->query('theme')
                : 'bondebladet';

            return view('demo.news', ['theme' => $theme]);
        })->name('demo.news');

        Route::get('/demo/news/article', function (Request $request) {
            $theme = in_array($request->query('theme'), Theme::NAMES, true)
                ? $request->query('theme')
                : 'bondebladet';

            return view('templates.news.article', [
                'article' => DemoArticle::make(),
                'theme' => $theme,
            ]);
        })->name('demo.news.article');
    }

    // The admin's chosen color mode. Outside the auth and guest groups on purpose: guests on the login page,
    // editors and admins can all switch.
    Route::post('/studio-mode', StudioModeController::class)->name('studio-mode.update');

    Route::middleware('guest')->group(function () {
        Route::get('/login', [AuthenticatedSessionController::class, 'create'])->name('login');
        Route::get('/auth/google/redirect', [GoogleAuthenticationController::class, 'redirect'])->name('auth.google.redirect');
        Route::get('/auth/google/callback', [GoogleAuthenticationController::class, 'callback'])->name('auth.google.callback');

        Route::post('/login', [AuthenticatedSessionController::class, 'store'])
            ->middleware([AllowPasswordLoginInDevelopment::class, 'throttle:5,1'])
            ->name('login.store');
    });

    Route::middleware('auth')->group(function () {
        Route::prefix('admin')->middleware('can:access-admin')->group(function () {
            Route::get('/', DashboardController::class)->name('admin.dashboard');
            Route::get('varningar', [WarningController::class, 'index'])->name('admin.warnings.index');
            Route::post('varningar/{warning}/meddela-admin', [WarningController::class, 'report'])->name('admin.warnings.report');
            Route::post('varningar/{warning}/atgardad', [WarningController::class, 'resolve'])->name('admin.warnings.resolve');
            // Kundlänkar: overview, search for one customer, and removal of a departing customer's links.
            Route::get('kundlankar', [BacklinkRemovalController::class, 'index'])->name('admin.backlinks.index');
            Route::delete('kundlankar', [BacklinkRemovalController::class, 'destroy'])->name('admin.backlinks.destroy');
            Route::get('backlankar', fn () => to_route('admin.backlinks.index', status: 301));
            Route::prefix('staff')->name('admin.staff.')->middleware('can:manage-staff')->group(function () {
                Route::get('/', [StaffController::class, 'index'])->name('index');
                Route::get('{user}/delete', [StaffController::class, 'confirmDeletion'])->name('confirm-delete');
                Route::post('{user}', [StaffController::class, 'update'])->name('update');
                Route::delete('{user}', [StaffController::class, 'destroy'])->name('destroy');
            });
            // Fetch interval, daily cap and automatic publishing are per magazine (Flöden), not global.
            Route::put('superblogs/{superblog}/automatik', [SuperblogAutomationController::class, 'update'])->name('admin.superblogs.automation.update');
            // Templates are a fixed catalog: admins may rename or deactivate them, but cannot create or delete them.
            Route::resource('templates', TemplateController::class)->except(['show', 'create', 'store', 'destroy'])->names('admin.templates');
            Route::prefix('superblogs/{superblog}/rss-sources')
                ->name('admin.superblogs.rss-sources.')
                ->scopeBindings()
                ->group(function () {
                    Route::get('/', [RssSourceController::class, 'index'])->name('index');
                    Route::get('create', [RssSourceController::class, 'create'])->name('create');
                    Route::post('/', [RssSourceController::class, 'store'])->name('store');
                    Route::get('{rssSource}/edit', [RssSourceController::class, 'edit'])->name('edit');
                    Route::put('{rssSource}', [RssSourceController::class, 'update'])->name('update');
                    Route::get('{rssSource}/delete', [RssSourceController::class, 'confirmDeletion'])->name('delete');
                    Route::delete('{rssSource}', [RssSourceController::class, 'destroy'])->name('destroy');
                    Route::post('{rssSource}/fetch', [RssSourceController::class, 'fetch'])->name('fetch');
                    Route::get('{rssSource}/items', [RssSourceController::class, 'items'])->name('items.index');
                    Route::post('{rssSource}/items/{rssItem}/article', [ArticleController::class, 'createFromRssItem'])->name('items.article.store');
                    Route::get('{rssSource}/items/clear', [RssSourceController::class, 'confirmClearItems'])->name('items.clear');
                    Route::delete('{rssSource}/items', [RssSourceController::class, 'clearItems'])->name('items.clear.destroy');
                    Route::get('{rssSource}/items/{rssItem}/delete', [RssSourceController::class, 'confirmItemDeletion'])->name('items.delete');
                    Route::delete('{rssSource}/items/{rssItem}', [RssSourceController::class, 'destroyItem'])->name('items.destroy');
                });
            Route::prefix('superblogs/{superblog}/articles')
                ->name('admin.superblogs.articles.')
                ->scopeBindings()
                ->group(function () {
                    Route::get('/', [ArticleController::class, 'superblogIndex'])->name('index');
                    Route::get('create', [ArticleController::class, 'create'])->name('create');
                    Route::post('/', [ArticleController::class, 'store'])->name('store');
                    Route::post('generate-image', [ArticleImageController::class, 'generate'])
                        ->middleware('throttle:6,1')->name('generate-image');
                    Route::post('find-image', [ArticleImageController::class, 'find'])
                        ->middleware('throttle:20,1')->name('find-image');
                    Route::put('selection', [ArticleController::class, 'updateSelection'])->name('selection.update');
                    Route::post('publication', [ArticleController::class, 'publishSelected'])->name('publish-selected');
                    Route::get('ai-status', [ArticleController::class, 'rewriteStatuses'])->name('ai-status');
                    Route::get('{article}/image', [ArticleMediaController::class, 'admin'])->name('image');
                    Route::get('{article}/edit', [ArticleController::class, 'edit'])->name('edit');
                    Route::put('{article}', [ArticleController::class, 'update'])->name('update');
                    Route::delete('{article}', [ArticleController::class, 'destroy'])->name('destroy');
                    Route::post('{article}/publish', [ArticleController::class, 'publish'])->name('publish');
                    Route::post('{article}/retry-ai', [ArticleController::class, 'retryRewrite'])->name('retry-ai');
                    Route::post('{article}/duplicate', [ArticleController::class, 'duplicate'])->name('duplicate');
                });
            Route::get('articles', [ArticleController::class, 'index'])->name('admin.articles.index');
            Route::get('publicerade', [DashboardController::class, 'published'])->name('admin.superblogs.published');
            Route::get('under-uppbyggnad', [DashboardController::class, 'drafts'])->name('admin.superblogs.drafts');
            Route::put('superblogs/{superblog}/theme', SuperblogThemeController::class)->name('admin.superblogs.theme.update');
            Route::post('superblogs/{superblog}/unpublish', [SuperblogController::class, 'unpublish'])->name('admin.superblogs.unpublish');
            Route::get('superblogs/{superblog}/preview', SuperblogPreviewController::class)->name('admin.superblogs.preview');
            Route::get('superblogs/{superblog}/preview/articles/{article}', [SuperblogPreviewController::class, 'article'])
                ->scopeBindings()
                ->name('admin.superblogs.preview.article');
            Route::get('superblogs/{superblog}/preview/sok', [SuperblogPreviewController::class, 'search'])->name('admin.superblogs.preview.search');
            Route::get('superblogs/{superblog}/preview/{page}', [SuperblogPreviewController::class, 'page'])
                ->where('page', MagazinePages::ROUTE_PATTERN)
                ->name('admin.superblogs.preview.page');
            Route::get('superblogs/{superblog}/sidor/{page}', [MagazinePageController::class, 'edit'])
                ->where('page', MagazinePages::ROUTE_PATTERN)
                ->name('admin.superblogs.pages.edit');
            Route::get('superblogs/{superblog}/delete', [SuperblogController::class, 'confirmDeletion'])->name('admin.superblogs.delete');
            Route::resource('superblogs', SuperblogController::class)->except(['index', 'show'])->names('admin.superblogs');
            // Register after resource routes so /superblogs/create keeps resolving to the create form.
            Route::get('superblogs/{superblog}', [SuperblogController::class, 'show'])->name('admin.superblogs.show');
        });
        Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');
    });
});

// Each magazine on its own domain. {superblog:domain} resolves through Superblog::resolveRouteBinding(), which
// finds the magazine with exactly that saved domain and redirects its www/non-www twin there. The domain is set
// per route because group domains do not support a binding field. Article bindings are scoped to that magazine.
Route::get('/', PublicSuperblogController::class)
    ->domain('{superblog:domain}')->where('superblog', '[^/]+')
    ->name('public.superblogs.show');
Route::get('robots.txt', [PublicSeoController::class, 'robots'])
    ->domain('{superblog:domain}')->where('superblog', '[^/]+')
    ->name('public.superblogs.robots');
Route::get('sitemap.xml', [PublicSeoController::class, 'sitemap'])
    ->domain('{superblog:domain}')->where('superblog', '[^/]+')
    ->name('public.superblogs.sitemap');
Route::get('articles/{article:published_slug}', [PublicArticleController::class, 'show'])
    ->domain('{superblog:domain}')->where('superblog', '[^/]+')->scopeBindings()
    ->name('public.superblogs.articles.show');
Route::get('articles/{article:published_slug}/image', [ArticleMediaController::class, 'public'])
    ->domain('{superblog:domain}')->where('superblog', '[^/]+')->scopeBindings()
    ->name('public.superblogs.articles.image');
// Reader search (App\Support\ArticleSearch). Throttled, since every search reads the magazine's published articles.
Route::get('sok', [PublicSearchController::class, 'show'])
    ->domain('{superblog:domain}')->where('superblog', '[^/]+')->middleware('throttle:60,1')
    ->name('public.superblogs.search');
// Om oss, Kontakt and Integritetspolicy (App\Support\MagazinePages).
Route::get('{page}', [PublicPageController::class, 'show'])
    ->domain('{superblog:domain}')->where(['superblog' => '[^/]+', 'page' => MagazinePages::ROUTE_PATTERN])
    ->name('public.superblogs.pages.show');
