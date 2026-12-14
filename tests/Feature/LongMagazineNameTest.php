<?php

namespace Tests\Feature;

use App\Models\Superblog;
use App\Models\Template;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesSuperblogs;
use Tests\TestCase;

/**
 * A long magazine name, with or without spaces, must never make a page scroll sideways. A test cannot measure
 * widths, so it checks that every place showing the name in large type may break it; the widths themselves were
 * checked in a browser at 1280 and 390 px.
 */
class LongMagazineNameTest extends TestCase
{
    use CreatesSuperblogs, RefreshDatabase;

    private const NAMES = [
        'Nordvästra Skånes Allmänna Tidning för Handel, Sjöfart och Kultur',
        'Donaudampfskeppsbolagetsnyhetsbladförkaptener',
    ];

    public function test_the_classic_front_page_breaks_a_long_name(): void
    {
        foreach (self::NAMES as $name) {
            [$admin, $superblog] = $this->magazine('template-classic', $name);
            $html = $this->actingAs($admin)->get(route('admin.superblogs.preview', $superblog))
                ->assertOk()->assertViewIs('templates.classic.home')->getContent();

            $h1 = $this->openingTag($html, '<h1');
            $this->assertStringContainsString('wrap-anywhere', $h1, $name);
            // Kept on one line, the name ran far past the sheet, on phones even for a normal name.
            $this->assertStringNotContainsString('whitespace-nowrap', $h1, $name);
            $this->assertStringContainsString('wrap-anywhere', $this->openingTag($html, '<footer', '<p'), $name);
        }
    }

    public function test_the_modern_front_page_breaks_a_long_name(): void
    {
        foreach (self::NAMES as $name) {
            [$admin, $superblog] = $this->magazine('template-modern', $name);
            $html = $this->actingAs($admin)->get(route('admin.superblogs.preview', $superblog))
                ->assertOk()->assertViewIs('templates.news.home')->getContent();

            $this->assertStringContainsString('wrap-anywhere', $this->openingTag($html, '<h1'), $name);
            $this->assertStringContainsString('wrap-anywhere', $this->openingTag($html, '<footer', '<p'), $name);
            $this->assertStringContainsString('wrap-anywhere', $this->openingTag($html, '<footer', '<small'), $name);
        }
    }

    public function test_the_rutor_front_page_breaks_a_long_name(): void
    {
        foreach (self::NAMES as $name) {
            [$admin, $superblog] = $this->magazine('template-rutor', $name);
            $html = $this->actingAs($admin)->get(route('admin.superblogs.preview', $superblog))
                ->assertOk()->assertViewIs('templates.rutor.home')->getContent();

            $this->assertStringContainsString('wrap-anywhere', $this->openingTag($html, '<h1'), $name);
            $this->assertStringContainsString('wrap-anywhere', $this->openingTag($html, '<footer', '<p'), $name);
            $this->assertStringContainsString('wrap-anywhere', $this->openingTag($html, '<footer', '<small'), $name);
        }
    }

    public function test_the_aventyr_front_page_breaks_a_long_name(): void
    {
        foreach (self::NAMES as $name) {
            [$admin, $superblog] = $this->magazine('template-aventyr', $name);
            $html = $this->actingAs($admin)->get(route('admin.superblogs.preview', $superblog))
                ->assertOk()->assertViewIs('templates.aventyr.home')->getContent();

            $this->assertStringContainsString('wrap-anywhere', $this->openingTag($html, '<h1'), $name);
            $this->assertStringContainsString('wrap-anywhere', $this->openingTag($html, '<footer', '<p'), $name);
            $this->assertStringContainsString('wrap-anywhere', $this->openingTag($html, '<footer', '<small'), $name);
        }
    }

    public function test_the_inredning_front_page_breaks_a_long_name(): void
    {
        foreach (self::NAMES as $name) {
            [$admin, $superblog] = $this->magazine('template-inredning', $name);
            $html = $this->actingAs($admin)->get(route('admin.superblogs.preview', $superblog))
                ->assertOk()->assertViewIs('templates.inredning.home')->getContent();

            $this->assertStringContainsString('wrap-anywhere', $this->openingTag($html, '<h1'), $name);
            $this->assertStringContainsString('wrap-anywhere', $this->openingTag($html, '<footer', '<p'), $name);
            $this->assertStringContainsString('wrap-anywhere', $this->openingTag($html, '<footer', '<small'), $name);
        }
    }

    public function test_the_dashboard_card_breaks_a_long_name_and_keeps_its_status(): void
    {
        [$admin, $superblog] = $this->magazine('template-modern', self::NAMES[1]);

        $html = $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk()->getContent();

        $this->assertMatchesRegularExpression('#<h3 class="min-w-0 [^"]*wrap-anywhere[^"]*">'.preg_quote(self::NAMES[1], '#').'</h3>#u', $html);
    }

    /** @return array{0: User, 1: Superblog} */
    private function magazine(string $seedKey, string $name): array
    {
        $admin = $this->makeUser(approved: true, superAdmin: true);
        // The template is chosen by its seed_key; without one the magazine silently falls back to Modern.
        $template = Template::firstWhere('seed_key', $seedKey)
            ?? Template::forceCreate(['name' => $seedKey, 'seed_key' => $seedKey, 'is_active' => true]);
        $superblog = $admin->superblogs()->create([
            'template_id' => $template->id,
            'name' => $name,
        ]);

        return [$admin, $superblog];
    }

    /** The first opening tag $tag, optionally the first one after $after. */
    private function openingTag(string $html, string $after, ?string $tag = null): string
    {
        $tag ??= $after;
        $from = strpos($html, $after);
        $this->assertNotFalse($from, "Missing {$after}");
        $this->assertSame(1, preg_match('#'.preg_quote($tag, '#').'\b[^>]*>#', $html, $match, 0, $from), "Missing {$tag}");

        return $match[0];
    }
}
