<?php

namespace Tests\Feature\Admin;

use App\Contracts\ArticleRewriteProvider;
use App\Exceptions\ArticleRewriteServiceUnavailableException;
use App\Jobs\RewriteRssArticle;
use App\Models\Article;
use App\Models\RssSource;
use App\Models\Superblog;
use App\Models\User;
use App\Models\Warning;
use App\Support\ArticleWorkingFingerprint;
use App\Support\RssFeedDnsResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use RuntimeException;
use Tests\Concerns\CreatesSuperblogs;
use Tests\TestCase;

class WarningsTest extends TestCase
{
    use CreatesSuperblogs, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        $this->mock(RssFeedDnsResolver::class)->shouldReceive('resolve')->andReturn(['93.184.216.34']);
    }

    public function test_a_failing_feed_raises_one_error_that_clears_when_the_next_fetch_works(): void
    {
        $admin = $this->makeUser(approved: true, superAdmin: true);
        $superblog = $this->makeSuperblog($admin);
        $source = $this->makeSource($superblog);

        Http::fakeSequence()->push('', 500)->push('', 500)->push($this->feed(), 200);

        $this->actingAs($admin)->post(route('admin.superblogs.rss-sources.fetch', [$superblog, $source]))->assertSessionHas('error');
        $this->post(route('admin.superblogs.rss-sources.fetch', [$superblog, $source]))->assertSessionHas('error');

        $warning = Warning::query()->sole();
        $this->assertSame(Warning::SEVERITY_ERROR, $warning->severity);
        $this->assertSame(2, $warning->occurrences);

        $this->get(route('admin.warnings.index'))->assertOk()
            ->assertSee('RSS-flödet kunde inte hämtas')
            ->assertSee('bg-studio-bad">Fel</span>', false)
            ->assertSee(route('admin.superblogs.edit', [$superblog, 'flik' => 'floden']), false);

        $this->post(route('admin.superblogs.rss-sources.fetch', [$superblog, $source]))->assertSessionHas('status');
        $this->assertNotNull($warning->fresh()->resolved_at);
        $this->get(route('admin.warnings.index'))->assertSee('Inga öppna varningar just nu.');
    }

    public function test_a_failed_ai_rewrite_raises_an_orange_warning_that_clears_when_the_rewrite_succeeds(): void
    {
        $admin = $this->makeUser(approved: true, superAdmin: true);
        $superblog = $this->makeSuperblog($admin);
        $editor = $this->assignedEditor($superblog);
        $article = $this->rssArticle($superblog);

        (new RewriteRssArticle($article->getKey(), 'token', 'fingerprint'))->failed(new RuntimeException('provider down'));

        $warning = Warning::query()->sole();
        $this->assertSame(Warning::SEVERITY_WARNING, $warning->severity);
        $this->assertSame($article->getKey(), $warning->article_id);
        $this->assertSame('failed', $article->fresh()->ai_status);

        $this->actingAs($editor)->get(route('admin.warnings.index'))->assertOk()
            ->assertSee('AI-omskrivningen misslyckades')
            ->assertSee('bg-studio-pending', false)
            ->assertSee(route('admin.superblogs.articles.edit', [$superblog, $article]), false)
            ->assertSee('Meddela admin')
            ->assertDontSee('Åtgärdad');

        $article->fresh()->forceFill(['ai_status' => 'queued'])->save();
        $this->assertNull($warning->fresh()->resolved_at, 'A retry in progress keeps the warning open.');

        $article->fresh()->forceFill(['ai_status' => 'ready', 'ai_error' => null])->save();
        $this->assertNotNull($warning->fresh()->resolved_at);
    }

    public function test_editors_report_warnings_and_only_admins_mark_them_handled(): void
    {
        $admin = $this->makeUser(approved: true, superAdmin: true);
        $superblog = $this->makeSuperblog($admin);
        $editor = $this->assignedEditor($superblog);
        $outsider = $this->makeUser(approved: true);
        $older = $this->warningFor($superblog, now()->subHour());
        $reported = $this->warningFor($superblog, now()->subDay());

        $this->actingAs($outsider)->get(route('admin.warnings.index'))->assertSee('Inga öppna varningar just nu.');
        $this->post(route('admin.warnings.report', $reported))->assertForbidden();

        $this->actingAs($editor)->post(route('admin.warnings.resolve', $reported))->assertForbidden();
        $this->post(route('admin.warnings.report', $reported))->assertRedirect(route('admin.warnings.index'));
        $this->assertSame($editor->getKey(), $reported->fresh()->reported_by);

        // The editor's report is listed first for admins even though it is older.
        $this->actingAs($admin)->get(route('admin.warnings.index'))
            ->assertSeeInOrder(['Meddelad till admin av '.$editor->name, $older->message]);

        $this->post(route('admin.warnings.resolve', $reported))->assertRedirect(route('admin.warnings.index'));
        $this->assertSame($admin->getKey(), $reported->fresh()->resolved_by);
        $this->assertNull($older->fresh()->resolved_at);
    }

    public function test_the_sidebar_badge_counts_open_warnings_and_turns_red_for_errors(): void
    {
        $admin = $this->makeUser(approved: true, superAdmin: true);
        $superblog = $this->makeSuperblog($admin);
        $this->warningFor($superblog, now());

        $this->actingAs($admin)->get(route('admin.dashboard'))
            ->assertSee('bg-studio-pending">1<span class="sr-only"> öppen varning</span>', false);

        $this->warningFor($superblog, now(), Warning::SEVERITY_ERROR);

        $this->get(route('admin.dashboard'))
            ->assertSee('bg-studio-bad">2<span class="sr-only"> öppna varningar, 1 fel</span>', false);
    }

    public function test_a_blocked_ai_service_raises_one_red_warning_for_all_staff_instead_of_one_per_article(): void
    {
        $admin = $this->makeUser(approved: true, superAdmin: true);
        $superblog = $this->makeSuperblog($admin);
        $editor = $this->assignedEditor($superblog);
        [$first, $second] = [$this->rssArticle($superblog), $this->rssArticle($superblog)];
        config()->set('services.article_rewriter.provider', 'openai');
        config()->set('services.article_rewriter.providers.openai', ['api_key' => 'test-key', 'model' => 'test-model', 'timeout' => 30]);
        Http::fake(['*' => Http::response(['error' => ['message' => 'quota exceeded']], 429)]);

        foreach ([$first, $second] as $article) {
            $job = $this->jobFor($article);
            try {
                app()->call([$job, 'handle']);
                $this->fail('A 429 response should fail the rewrite.');
            } catch (ArticleRewriteServiceUnavailableException $exception) {
                $job->failed($exception);
            }
        }

        $warning = Warning::query()->sole();
        $this->assertSame(Warning::TYPE_AI_SERVICE_UNAVAILABLE, $warning->type);
        $this->assertNull($warning->superblog_id);
        $this->assertSame(2, $warning->occurrences);
        $this->assertSame('failed', $first->fresh()->ai_status);

        $this->actingAs($admin)->get(route('admin.warnings.index'))
            ->assertSee('AI-tjänsten är blockerad')->assertSee('Alla magasin')->assertSee('kvoten eller anropsgränsen är nådd');
        // Editors see it too, but can only notify an admin.
        $this->actingAs($editor)->get(route('admin.warnings.index'))
            ->assertSee('AI-tjänsten är blockerad')->assertSee('Meddela admin')->assertDontSee('Åtgärdad');
        $this->post(route('admin.warnings.resolve', $warning))->assertForbidden();
        $this->post(route('admin.warnings.report', $warning))->assertRedirect(route('admin.warnings.index'));
        $this->assertSame($editor->getKey(), $warning->fresh()->reported_by);
        $this->actingAs($this->makeUser())->get(route('admin.warnings.index'))->assertForbidden();

        // The next rewrite that gets through clears the service warning.
        $third = $this->rssArticle($superblog);
        Http::swap(new HttpFactory);
        Http::fake(['*' => Http::response($this->openAiRewrite(), 200)]);
        app()->call([$this->jobFor($third), 'handle']);

        $this->assertSame('ready', $third->fresh()->ai_status);
        $this->assertNotNull($warning->fresh()->resolved_at);
    }

    public function test_rejected_keys_and_quota_errors_are_recognised_for_every_provider(): void
    {
        foreach (['openai', 'anthropic', 'gemini'] as $provider) {
            config()->set('services.article_rewriter.provider', $provider);
            config()->set('services.article_rewriter.providers.'.$provider, ['api_key' => 'test-key', 'model' => 'test-model', 'timeout' => 30]);

            foreach ([401 => 'API-nyckeln', 403 => 'API-nyckeln', 429 => 'kvoten'] as $status => $text) {
                Http::swap(new HttpFactory);
                Http::fake(['*' => Http::response(['error' => ['message' => 'details']], $status)]);

                try {
                    app(ArticleRewriteProvider::class)->rewrite('Källa', 'Text');
                    $this->fail("{$provider} accepted HTTP {$status}.");
                } catch (ArticleRewriteServiceUnavailableException $exception) {
                    $this->assertStringContainsString($text, $exception->warningMessage);
                }
            }
        }
    }

    private function jobFor(Article $article): RewriteRssArticle
    {
        $article->refresh();

        return new RewriteRssArticle((int) $article->getKey(), (string) $article->ai_job_token, app(ArticleWorkingFingerprint::class)->for($article));
    }

    private function openAiRewrite(): array
    {
        $payload = [
            'title' => 'Omskriven rubrik',
            'introduction' => 'En omskriven introduktion som är tillräckligt lång för artikeln.',
            'sections' => [['heading' => 'Detaljer', 'paragraphs' => ['Brödtext.'], 'bullet_items' => [], 'numbered_items' => [], 'subsections' => []]],
        ];

        return ['output' => [['type' => 'message', 'content' => [['type' => 'output_text', 'text' => json_encode($payload)]]]]];
    }

    private function warningFor(Superblog $superblog, $at, string $severity = Warning::SEVERITY_WARNING): Warning
    {
        return Warning::query()->create([
            'superblog_id' => $superblog->getKey(),
            'type' => Warning::TYPE_AI_REWRITE_FAILED,
            'severity' => $severity,
            'article_id' => $this->rssArticle($superblog)->getKey(),
            'message' => 'Fel '.uniqid(),
            'last_occurred_at' => $at,
        ]);
    }

    private function assignedEditor(Superblog $superblog): User
    {
        $editor = $this->makeUser(approved: true);
        $superblog->staff()->attach($editor->getKey());

        return $editor;
    }

    private function rssArticle(Superblog $superblog): Article
    {
        $item = $this->makeSource($superblog)->rssItems()->create(['title' => 'Källa', 'url' => 'https://news.example/'.uniqid(), 'content' => 'Originaltext med fakta.']);
        $article = $superblog->articles()->create([
            'rss_item_id' => $item->getKey(),
            'title' => 'RSS-artikel '.uniqid(),
            'slug' => 'rss-'.uniqid(),
            'content' => '<p>Text.</p>',
            'source_type' => 'rss',
            'status' => 'draft',
        ]);
        $article->forceFill(['ai_status' => 'queued', 'ai_job_token' => 'token'])->save();

        return $article;
    }

    private function makeSource(Superblog $superblog): RssSource
    {
        return $superblog->rssSources()->create(['name' => 'Nyheter', 'url' => 'https://feeds.example.com/'.uniqid().'.xml', 'is_active' => true]);
    }

    private function feed(): string
    {
        return '<?xml version="1.0"?><rss version="2.0"><channel><title>Feed</title><item><guid>s1</guid><title>A story</title>'
            .'<link>https://news.example/story</link><description>A summary</description></item></channel></rss>';
    }
}
