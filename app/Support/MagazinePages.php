<?php

namespace App\Support;

use App\Models\Article;
use App\Models\Superblog;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * The fixed pages of every magazine: Om oss, Kontakt and Integritetspolicy (decided 14 December 2026).
 *
 * Each page is an article with articles.page set to its slug and source_type 'page', so staff edit it in the
 * article editor and publish it like any article. The row is made the first time someone opens the page in the
 * editor, starting from the default text below. Until a version of it is published, the magazine shows that
 * default text, so every page always exists. Article's global scope keeps pages out of every article list.
 */
class MagazinePages
{
    /** Slug => title. The slug is the page's URL path on the magazine's domain. */
    public const PAGES = [
        'om-oss' => 'Om oss',
        'kontakt' => 'Kontakt',
        'integritetspolicy' => 'Integritetspolicy',
    ];

    /** The {page} route parameter: exactly one of the slugs above. */
    public const ROUTE_PATTERN = 'om-oss|kontakt|integritetspolicy';

    public static function title(string $slug): string
    {
        return self::PAGES[$slug];
    }

    /** The page's article, or null while it has never been opened in the editor. */
    public static function article(Superblog $superblog, string $slug): ?Article
    {
        return $superblog->magazinePages()->where('page', $slug)->first();
    }

    /** The page's article, made from the default text the first time someone edits it. */
    public static function articleForEditing(Superblog $superblog, string $slug): Article
    {
        if ($article = self::article($superblog, $slug)) {
            return $article;
        }

        $article = new Article([
            'superblog_id' => $superblog->getKey(),
            'title' => self::title($slug),
            'slug' => ArticleSlug::forTitle($superblog, self::title($slug)),
            'content' => '',
            'source_type' => 'page',
            'status' => 'draft',
            'is_selected_for_publication' => false,
        ]);
        // page is not mass assignable: only this method makes pages.
        $article->forceFill(['page' => $slug]);
        app(ArticleContentDocument::class)->storeOn($article, self::defaultDocument($superblog->name, $slug));

        try {
            $article->save();
        } catch (UniqueConstraintViolationException) {
            // Someone else opened the same page at the same moment; theirs is the page.
            return self::article($superblog, $slug) ?? throw new \RuntimeException("Page {$slug} could not be created.");
        }

        return $article;
    }

    /**
     * Where the page is edited and how it stands: 'default' (never edited, shows the default text), 'draft'
     * (edited but never published, still shows the default text) or 'published'.
     *
     * @return array{slug: string, title: string, status: string, changed: bool}
     */
    public static function overview(Superblog $superblog): array
    {
        $articles = $superblog->magazinePages()->get()->keyBy('page');
        $snapshots = app(ArticlePublicationSnapshot::class);

        return collect(self::PAGES)->map(function (string $title, string $slug) use ($articles, $snapshots): array {
            $article = $articles->get($slug);

            return [
                'slug' => $slug,
                'title' => $title,
                'status' => match (true) {
                    $article === null => 'default',
                    $article->status === 'published' && $article->published_snapshot !== null => 'published',
                    default => 'draft',
                },
                'changed' => $article !== null && $article->status === 'published' && $snapshots->hasWorkingChanges($article),
            ];
        })->values()->all();
    }

    /**
     * The page inside its template's own layout, the same one as the article page. Public pages and the preview
     * of a published magazine show the published version; the preview of an offline magazine shows the saved
     * working version, as for articles. Without either, the default text.
     */
    public static function view(Superblog $superblog, string $slug, bool $isPreview): View
    {
        $templates = config('templates.list', []);
        $layout = $templates[(string) $superblog->template?->seed_key]['page_layout']
            ?? $templates[config('templates.default')]['page_layout']
            ?? 'layouts.public';

        $snapshots = app(ArticlePublicationSnapshot::class);
        $article = $superblog->magazinePages()->where('page', $slug)->with(['articleLinks', 'image'])->first();
        $content = null;

        if ($article && $article->status === 'published' && $article->published_snapshot && ($superblog->status === 'published' || ! $isPreview)) {
            $snapshot = $article->published_snapshot;
            $content = app(ArticlePage::class)->content($superblog, $snapshots->apply($article), $snapshot, $isPreview);
        } elseif ($article && $isPreview && $superblog->status !== 'published') {
            $content = app(ArticlePage::class)->content($superblog, $article, $snapshots->capture($article), $isPreview);
        }

        $content ??= [
            'title' => self::title($slug),
            'body_html' => app(ArticleContentHtmlRenderer::class)->render(self::defaultDocument($superblog->name, $slug)),
            'description' => '',
        ];

        return view('templates.page', [
            'layout' => $layout,
            'slug' => $slug,
            'title' => $content['title'],
            'description' => $content['description'],
            'bodyHtml' => $content['body_html'],
            'theme' => Theme::forSuperblog($superblog),
            'siteName' => $superblog->name,
            'homeUrl' => $isPreview ? route('admin.superblogs.preview', $superblog) : PublicSite::homeUrl($superblog),
            'isPreview' => $isPreview,
            'editUrl' => $isPreview ? route('admin.superblogs.pages.edit', [$superblog, $slug]) : null,
            'pageLinks' => self::links($superblog, $isPreview),
            'searchUrl' => ArticleSearch::url($superblog, $isPreview),
        ]);
    }

    /** Slug => ['title' => ..., 'url' => ...], for the header menu and the footer. The preview links to its own pages. */
    public static function links(Superblog $superblog, bool $isPreview): array
    {
        $links = [];
        foreach (self::PAGES as $slug => $title) {
            $links[$slug] = ['title' => $title, 'url' => self::url($superblog, $slug, $isPreview)];
        }

        return $links;
    }

    public static function url(Superblog $superblog, string $slug, bool $isPreview): string
    {
        return $isPreview
            ? route('admin.superblogs.preview.page', [$superblog, $slug])
            : PublicSite::pageUrl($superblog, $slug);
    }

    /**
     * The default text as an article document: an introduction first, as every document needs, then paragraphs
     * and H2 headings. It names the magazine and the publisher from config/publisher.php.
     *
     * @return array{version: int, blocks: list<array<string, mixed>>}
     */
    public static function defaultDocument(string $magazineName, string $slug): array
    {
        $publisher = config('publisher.name');
        $email = config('publisher.email');
        $contact = $email ? "på {$email}" : 'via kontaktsidan';

        $blocks = match ($slug) {
            'om-oss' => [
                ['introduction', "{$magazineName} är ett digitalt magasin som ges ut av {$publisher}."],
                ['paragraph', 'Vi publicerar artiklar inom magasinets ämnesområde. En del artiklar bygger på nyheter från andra källor och bearbetas med hjälp av AI. Källan anges alltid i artikeln.'],
                ['paragraph', "Har du frågor, synpunkter eller tips? Kontakta redaktionen {$contact}."],
            ],
            'kontakt' => [
                ['introduction', "Har du frågor, synpunkter eller tips till {$magazineName}? Hör av dig till redaktionen, så svarar vi så snart vi kan."],
                ['paragraph', 'Hittar du ett fel i en artikel vill vi gärna veta det, så att vi kan rätta det.'],
            ],
            'integritetspolicy' => [
                ['introduction', "{$publisher} är personuppgiftsansvarig för {$magazineName}. Här beskriver vi hur vi hanterar personuppgifter när du besöker webbplatsen."],
                ['heading', 'Cookies'],
                ['paragraph', 'Webbplatsen använder bara cookies som behövs för att den ska fungera. Vi använder inga cookies för statistik, spårning eller marknadsföring.'],
                ['heading', 'När du kontaktar oss'],
                ['paragraph', 'Skickar du e-post till oss sparar vi ditt namn, din e-postadress och det du skriver, för att kunna svara dig. Uppgifterna sparas inte längre än vad som behövs för det.'],
                ['heading', 'Dina rättigheter'],
                ['paragraph', "Du har rätt att få veta vilka personuppgifter vi har om dig, att få felaktiga uppgifter rättade och att få dina uppgifter raderade. Kontakta oss {$contact}. Är du missnöjd med hur vi hanterar dina uppgifter kan du klaga hos Integritetsskyddsmyndigheten (IMY)."],
            ],
        };

        // Through validate(), so the document has the same canonical form as one saved by the editor.
        return app(ArticleContentDocument::class)->validate([
            'version' => 1,
            'blocks' => array_map(fn (array $block): array => $block[0] === 'heading'
                ? ['id' => (string) Str::uuid(), 'type' => 'heading', 'level' => 2, 'runs' => [['text' => $block[1]]]]
                : ['id' => (string) Str::uuid(), 'type' => $block[0], 'runs' => [['text' => $block[1]]]], $blocks),
        ]);
    }
}
