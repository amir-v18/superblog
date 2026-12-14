<?php

namespace Tests\Unit;

use Illuminate\Support\Facades\File;
use PHPUnit\Framework\TestCase;

/**
 * Guards against an editor "quick fix" that rewrites a class list and drops its closing quote and >, as happened in
 * Äventyr: the page still renders, so no other test notices, but the next tag ends up inside the attribute.
 */
class BladeClassAttributesTest extends TestCase
{
    public function test_no_view_leaves_a_class_attribute_open_before_the_next_tag(): void
    {
        $broken = [];

        foreach (File::allFiles(dirname(__DIR__, 2).'/resources/views') as $file) {
            if (! str_ends_with($file->getFilename(), '.blade.php')) {
                continue;
            }

            $lines = explode("\n", $file->getContents());
            foreach ($lines as $index => $line) {
                if (! preg_match('/class="[^"]*$/', $line)) {
                    continue;
                }

                // A class list may span lines, but never runs into a new tag.
                $next = '';
                foreach (array_slice($lines, $index + 1) as $following) {
                    if (trim($following) !== '') {
                        $next = trim($following);
                        break;
                    }
                }

                if (str_starts_with($next, '<')) {
                    $broken[] = $file->getRelativePathname().':'.($index + 1);
                }
            }
        }

        $this->assertSame([], $broken, 'A class attribute is left open: the closing quote and > are missing.');
    }
}
