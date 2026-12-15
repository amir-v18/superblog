<?php

namespace Tests\Feature\Admin;

use App\Http\Controllers\StudioModeController;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesSuperblogs;
use Tests\TestCase;

/**
 * The few admin spots with set palette colors keep their classes and only get extra light-mode classes.
 */
class StudioModeEdgeCasesTest extends TestCase
{
    use CreatesSuperblogs, RefreshDatabase;

    public function test_the_login_error_uses_the_error_tokens_in_both_modes(): void
    {
        $classes = 'mt-5 rounded-lg border border-studio-bad/30 bg-studio-bad-bg p-3 text-sm text-studio-bad';

        // Same markup in both modes: the tokens switch colors under the light attribute.
        foreach ([null, 'light'] as $mode) {
            $request = $this->withSession(['error' => 'Inloggningen misslyckades.']);
            if ($mode) {
                $request = $request->withCookie(StudioModeController::COOKIE, $mode);
            }

            $request->get(route('login'))->assertOk()
                ->assertSee('<p role="alert" class="'.$classes.'">Inloggningen misslyckades.</p>', false);
        }
    }

    public function test_the_unpublish_button_uses_the_studio_bad_tokens_and_asks_for_confirmation(): void
    {
        $admin = $this->makeUser(approved: true, superAdmin: true);
        $superblog = $this->makeSuperblog($admin);
        $superblog->update(['status' => 'published']);

        $this->actingAs($admin)
            ->get(route('admin.superblogs.edit', [$superblog, 'flik' => 'publicera']))->assertOk()
            ->assertSee('data-open-dialog="unpublish-superblog" class="rounded-lg border border-studio-bad/50 px-4 py-2 text-sm font-semibold text-studio-bad hover:bg-studio-bad/12 studio-focus-ring">Avpublicera magasinet</button>', false)
            ->assertSee('<dialog id="unpublish-superblog"', false)
            ->assertSee('Ta offline</button>', false)
            ->assertDontSee('text-red-700', false);
    }
}
