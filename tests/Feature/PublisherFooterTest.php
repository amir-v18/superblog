<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CreatesPublishedArticleSnapshots;
use Tests\Concerns\CreatesSuperblogs;
use Tests\TestCase;

/** The publisher and contact details (JUR-04) appear in the footer of every template, on both kinds of page. */
class PublisherFooterTest extends TestCase
{
    use CreatesPublishedArticleSnapshots, CreatesSuperblogs, RefreshDatabase;

    public static function templates(): array
    {
        return array_map(fn (string $key) => [$key], array_combine(
            ['Modern', 'Klassisk', 'Rutor', 'Äventyr', 'Inredning'],
            ['template-modern', 'template-classic', 'template-rutor', 'template-aventyr', 'template-inredning'],
        ));
    }

    #[DataProvider('templates')]
    public function test_the_footer_shows_the_publisher_on_the_front_page_and_the_article_page(string $seedKey): void
    {
        config(['publisher.email' => 'redaktion@example.test', 'publisher.org_number' => '556000-0000']);
        $admin = $this->makeUser(approved: true, superAdmin: true);
        $superblog = $this->makeSuperblog($admin);
        $superblog->template->forceFill(['seed_key' => $seedKey])->save();
        $superblog->update(['name' => 'Tidningen', 'status' => 'published', 'domain' => 'tidningen.test']);
        $article = $this->snapshotPublishedArticle($superblog->articles()->create([
            'title' => 'En artikel',
            'slug' => 'en-artikel',
            'content' => '<p>Text.</p>',
            'source_type' => 'manual',
            'status' => 'published',
            'is_selected_for_publication' => true,
            'published_at' => now()->subHour(),
        ]));

        foreach ([
            route('public.superblogs.show', $superblog),
            route('public.superblogs.articles.show', [$superblog, $article]),
        ] as $url) {
            $footer = $this->footer($this->get($url)->assertOk()->getContent());

            $this->assertStringContainsString('Utgivare: Våning 18 AB · Ansvarig utgivare: Redaktionen på <span data-live-name>Tidningen</span>', $footer, $url);
            $this->assertStringContainsString('href="mailto:redaktion@example.test"', $footer, $url);
            $this->assertStringContainsString('Org.nr 556000-0000', $footer, $url);
        }
    }

    public function test_missing_contact_details_are_left_out_rather_than_shown_empty(): void
    {
        config(['publisher.email' => null, 'publisher.org_number' => null]);
        $admin = $this->makeUser(approved: true, superAdmin: true);
        $superblog = $this->makeSuperblog($admin);
        $superblog->update(['status' => 'published', 'domain' => 'tidning.test']);

        $footer = $this->footer($this->get(route('public.superblogs.show', $superblog))->assertOk()->getContent());

        $this->assertStringContainsString('Utgivare: Våning 18 AB', $footer);
        $this->assertStringNotContainsString('Kontakt:', $footer);
        $this->assertStringNotContainsString('Org.nr', $footer);
    }

    private function footer(string $html): string
    {
        $start = strrpos($html, '<footer');
        $this->assertNotFalse($start, 'The page has no footer.');

        return substr($html, $start, strpos($html, '</footer>', $start) - $start);
    }
}
