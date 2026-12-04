<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\BacklinkRemover;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Admins and editors remove a departing customer's links from the magazines they can manage. */
class BacklinkRemovalController extends Controller
{
    public function index(Request $request, BacklinkRemover $remover): View
    {
        $input = $request->query('doman');
        $host = is_string($input) ? BacklinkRemover::normalizeHost($input) : null;
        $invalid = is_string($input) && trim($input) !== '' && $host === null;

        return view('admin.backlinks.index', [
            'input' => is_string($input) ? $input : '',
            'host' => $host,
            'invalid' => $invalid,
            'findings' => $host ? $remover->preview($request->user(), $host) : collect(),
        ]);
    }

    public function destroy(Request $request, BacklinkRemover $remover): RedirectResponse
    {
        $host = BacklinkRemover::normalizeHost($request->string('doman')->toString());
        if ($host === null) {
            throw ValidationException::withMessages(['doman' => 'Ange en giltig domän, till exempel kund.se.']);
        }

        ['cleaned' => $cleaned, 'withdrawn' => $withdrawn] = $remover->remove($request->user(), $host);

        $message = match (true) {
            $cleaned === 0 => "Inga länkar till {$host} hittades.",
            $cleaned === 1 => "Länkarna till {$host} togs bort ur 1 artikel.",
            default => "Länkarna till {$host} togs bort ur {$cleaned} artiklar.",
        };
        if ($withdrawn > 0) {
            $message .= $withdrawn === 1
                ? ' I 1 artikel kunde meningen med produktlänken inte tas bort, så den har satts som utkast. Se Varningar.'
                : " I {$withdrawn} artiklar kunde meningen med produktlänken inte tas bort, så de har satts som utkast. Se Varningar.";
        }

        return to_route('admin.backlinks.index')->with('status', $message);
    }
}
