<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\BacklinkRemover;
use App\Support\CustomerLinkOverview;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Kundlänkar: an overview of the customer links in the magazines the user can manage, a search for one customer,
 * and removal of a departing customer's links. Admins and editors alike; editors only see their assigned magazines.
 */
class BacklinkRemovalController extends Controller
{
    private const CUSTOMERS_PER_PAGE = 25;

    public function index(Request $request, CustomerLinkOverview $overview, BacklinkRemover $remover): View|RedirectResponse
    {
        $user = $request->user();
        $search = trim($request->string('sok')->toString());

        // A customer's page: ?doman=kund.se (from the list, or a search that names one customer exactly).
        $input = $request->query('doman');
        if (is_string($input) && trim($input) !== '') {
            $host = BacklinkRemover::normalizeHost($input);

            return view('admin.backlinks.customer', [
                'input' => $input,
                'host' => $host,
                'magazines' => $host ? $overview->customer($user, $host) : collect(),
                'findings' => $host ? $remover->preview($user, $host) : collect(),
            ]);
        }

        // "https://www.kund.se/" names the customer kund.se exactly, so it opens the customer's page.
        $exact = BacklinkRemover::normalizeHost($search);
        if ($exact !== null && $overview->customers($user)->contains('host', $exact)) {
            return to_route('admin.backlinks.index', ['doman' => $exact]);
        }
        $sort = array_key_exists($request->query('sortera'), CustomerLinkOverview::CUSTOMER_SORTS) ? $request->query('sortera') : 'lankar';
        $customers = $overview->customers($user, $search, $sort);

        // 25 customers a page, keeping the search and sort order in the page links (?sida=N); a page past the end
        // shows the last one.
        $lastPage = max(1, (int) ceil($customers->count() / self::CUSTOMERS_PER_PAGE));
        $page = min(max(1, (int) $request->query('sida', 1)), $lastPage);
        $customerPage = new LengthAwarePaginator(
            $customers->forPage($page, self::CUSTOMERS_PER_PAGE)->values(),
            $customers->count(),
            self::CUSTOMERS_PER_PAGE,
            $page,
            ['path' => route('admin.backlinks.index'), 'pageName' => 'sida'],
        );
        $customerPage->appends(array_filter(['sok' => $search, 'sortera' => $sort === 'lankar' ? null : $sort]));

        return view('admin.backlinks.index', [
            'search' => $search,
            'sort' => $sort,
            'totals' => $overview->totals($user),
            'customers' => $customerPage,
            'magazines' => $overview->magazines($user),
        ]);
    }

    public function destroy(Request $request, BacklinkRemover $remover): RedirectResponse
    {
        $host = BacklinkRemover::normalizeHost($request->string('doman')->toString());
        if ($host === null) {
            throw ValidationException::withMessages(['doman' => 'Ange en giltig domän, till exempel kund.se.']);
        }

        $cleaned = $remover->remove($request->user(), $host);

        $message = match (true) {
            $cleaned === 0 => "Inga länkar till {$host} hittades.",
            $cleaned === 1 => "Länkarna till {$host} togs bort ur 1 artikel. Texten finns kvar.",
            default => "Länkarna till {$host} togs bort ur {$cleaned} artiklar. Texten finns kvar.",
        };

        return to_route('admin.backlinks.index')->with('status', $message);
    }
}
