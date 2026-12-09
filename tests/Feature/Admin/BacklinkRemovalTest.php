<?php

namespace Tests\Feature\Admin;

use App\Enums\ArticleContentFormat;
use App\Models\Article;
use App\Models\Superblog;
use App\Models\Warning;
use App\Support\ArticleContentDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Tests\Concerns\CreatesPublishedArticleSnapshots;
use Tests\Concerns\CreatesSuperblogs;
use Tests\TestCase;

class BacklinkRemovalTest extends TestCase
{
    use CreatesPublishedArticleSnapshots, CreatesSuperblogs, RefreshDatabase;

    public function test_customer_links_are_unwrapped_in_the_working_and_live_versions_and_their_sentences_stay(): void
    {
        $admin = $this->makeUser(approved: true, superAdmin: true);
        $superblog = $this->makeSuperblog($admin);
        $article = $this->publishedArticle($superblog, [
            $this->block('introduction', [$this->textRun('En introduktion om hösten och nya produkter för hemmet.')]),
            $this->block('paragraph', [
                $this->textRun('Första meningen stannar. Köp '),
                $this->textRun('Mjuka lampan', 'http://www.kund.se/lampa/'),
                $this->textRun(' i dag. Sista meningen stannar.'),
            ]),
            $this->block('paragraph', [
                $this->textRun('Läs mer hos '),
                $this->textRun('leverantören', 'https://kund.se/om'),
                $this->textRun(' och hos '),
                $this->textRun('grannen', 'https://www.kund.se/'),
                $this->textRun(' och '),
                $this->textRun('butiken', 'https://shop.kund.se/'),
                $this->textRun('.'),
            ]),
        ], [
            ['type' => 'product', 'url' => 'https://kund.se/lampa', 'anchor_text' => 'Mjuka lampan'],
            ['type' => 'brand', 'url' => 'https://kund.se', 'anchor_text' => 'Kund AB'],
            ['type' => 'brand', 'url' => 'https://annan.se', 'anchor_text' => 'Annan AB'],
        ]);

        $this->actingAs($admin)->get(route('admin.backlinks.index', ['doman' => 'https://KUND.se/något']))
            ->assertOk()->assertSee('1 artikel länkar')->assertSee('Bara länken försvinner');

        $this->delete(route('admin.backlinks.destroy'), ['doman' => 'kund.se'])
            ->assertRedirect(route('admin.backlinks.index'))
            ->assertSessionHas('status', 'Länkarna till kund.se togs bort ur 1 artikel. Texten finns kvar.');

        $article->refresh();
        $paragraphs = $this->paragraphTexts($article->content);
        // Only the link goes: the sentence with the customer link stays (decided 9 December 2026).
        $this->assertSame('Första meningen stannar. Köp Mjuka lampan i dag. Sista meningen stannar.', $paragraphs[1]);
        $this->assertSame('Läs mer hos leverantören och hos grannen och butiken.', $paragraphs[2]);
        $this->assertStringNotContainsString('//kund.se', $article->content);
        $this->assertStringNotContainsString('www.kund.se', $article->content, 'www is the same customer.');
        $this->assertStringContainsString('https://shop.kund.se/', $article->content, 'Other subdomains are other hosts.');
        $this->assertSame(['https://annan.se'], $article->articleLinks()->pluck('url')->all());

        // The live version is cleaned too, without republishing, and stays published.
        $this->assertSame('published', $article->status);
        $this->assertTrue($article->is_selected_for_publication);
        $this->assertSame($article->content, $article->published_snapshot['content']);
        $this->assertSame(['https://annan.se'], array_column($article->published_snapshot['article_links'], 'url'));
        $this->assertTrue($article->content_modified_at->isToday());
        $this->assertSame('2026-12-01', $article->published_at->toDateString());
        $this->assertSame(0, Warning::query()->count());
    }

    public function test_a_formatted_legacy_link_is_unwrapped_and_the_article_stays_live_without_a_warning(): void
    {
        $admin = $this->makeUser(approved: true, superAdmin: true);
        $superblog = $this->makeSuperblog($admin);
        $article = $superblog->articles()->create([
            'title' => 'Formaterad artikel',
            'slug' => 'formaterad-artikel',
            'content' => '<p>Intro.</p><p>Köp <strong>nu</strong> <a href="https://kund.se/x">Lampan <em>X</em></a> i dag.</p><p>Se <a href="https://kund.se">kundens sida</a> också.</p>',
            'content_format' => ArticleContentFormat::LegacyHtml,
            'source_type' => 'manual',
            'status' => 'published',
            'is_selected_for_publication' => true,
            'published_at' => Carbon::parse('2026-12-01 10:00:00'),
        ]);
        $article->articleLinks()->create(['type' => 'product', 'url' => 'https://kund.se/x', 'anchor_text' => 'Lampan X']);
        $article = $this->snapshotPublishedArticle($article->fresh());

        $this->actingAs($admin)->delete(route('admin.backlinks.destroy'), ['doman' => 'kund.se'])
            ->assertSessionHas('status', 'Länkarna till kund.se togs bort ur 1 artikel. Texten finns kvar.');

        // Unwrapping cannot fail, so the article keeps its state and no warning is raised.
        $article->refresh();
        $this->assertSame('<p>Intro.</p><p>Köp <strong>nu</strong> Lampan <em>X</em> i dag.</p><p>Se kundens sida också.</p>', $article->content);
        $this->assertSame($article->content, $article->published_snapshot['content']);
        $this->assertSame('published', $article->status);
        $this->assertTrue($article->is_selected_for_publication);
        $this->assertSame(0, $article->articleLinks()->count());
        $this->assertSame(0, Warning::query()->count());
    }

    public function test_editors_only_clean_their_assigned_magazines(): void
    {
        $admin = $this->makeUser(approved: true, superAdmin: true);
        $assigned = $this->makeSuperblog($admin);
        $other = $admin->superblogs()->create(['template_id' => $assigned->template_id, 'name' => 'Annat magasin']);
        $editor = $this->makeUser(approved: true);
        $assigned->staff()->attach($editor->getKey());

        $mine = $this->draftWithLink($assigned);
        $theirs = $this->draftWithLink($other);

        $this->actingAs($editor)->get(route('admin.backlinks.index', ['doman' => 'kund.se']))
            ->assertSee($mine->title)->assertDontSee($theirs->title);
        $this->delete(route('admin.backlinks.destroy'), ['doman' => 'kund.se']);

        $this->assertSame(0, $mine->articleLinks()->count());
        $this->assertSame(1, $theirs->articleLinks()->count());
    }

    public function test_an_invalid_domain_is_rejected(): void
    {
        $admin = $this->makeUser(approved: true, superAdmin: true);

        $this->actingAs($admin)->get(route('admin.backlinks.index', ['doman' => 'inte en domän']))->assertSee('Ange en giltig domän');
        $this->delete(route('admin.backlinks.destroy'), ['doman' => 'inte en domän'])->assertSessionHasErrors('doman');
    }

    private function draftWithLink(Superblog $superblog): Article
    {
        $article = $superblog->articles()->create([
            'title' => 'Artikel '.Str::random(6), 'slug' => Str::random(10), 'content' => '<p>Text.</p>',
            'source_type' => 'manual', 'status' => 'draft',
        ]);
        $article->articleLinks()->create(['type' => 'brand', 'url' => 'https://kund.se', 'anchor_text' => 'Kund']);

        return $article;
    }

    private function publishedArticle(Superblog $superblog, array $blocks, array $links): Article
    {
        $article = $superblog->articles()->create([
            'title' => 'Hösten hemma',
            'slug' => 'hosten-hemma',
            'content' => app(ArticleContentDocument::class)->serialize(['version' => 1, 'blocks' => $blocks]),
            'content_format' => ArticleContentFormat::BlocksV1,
            'source_type' => 'manual',
            'status' => 'published',
            'is_selected_for_publication' => true,
            'published_at' => Carbon::parse('2026-12-01 10:00:00'),
        ]);
        foreach ($links as $link) {
            $article->articleLinks()->create($link);
        }

        return $this->snapshotPublishedArticle($article->fresh());
    }

    private function block(string $type, array $runs): array
    {
        return ['id' => (string) Str::uuid(), 'type' => $type, 'runs' => $runs];
    }

    private function textRun(string $text, ?string $href = null): array
    {
        return ['text' => $text, 'marks' => [], 'size' => 'normal'] + ($href ? ['href' => $href] : []);
    }

    /** @return list<string> */
    private function paragraphTexts(string $content): array
    {
        return array_map(
            fn (array $block): string => implode('', array_column($block['runs'], 'text')),
            app(ArticleContentDocument::class)->deserialize($content)['blocks'],
        );
    }
}
