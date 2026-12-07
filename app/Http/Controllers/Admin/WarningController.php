<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Warning;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class WarningController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();

        // Admins see editor reports first; everyone then sees errors before warnings, newest first.
        $warnings = Warning::query()->open()->visibleTo($user)
            ->with(['superblog:id,name', 'reporter:id,name', 'article:id,title', 'rssSource:id,url'])
            ->when($user->is_super_admin, fn ($query) => $query->orderByRaw('reported_at is null'))
            ->orderByRaw("severity = 'error' desc")
            ->orderByDesc('last_occurred_at')
            ->orderByDesc('id')
            ->get();

        return view('admin.warnings.index', compact('warnings'));
    }

    public function report(Request $request, Warning $warning): RedirectResponse
    {
        Gate::authorize('report', $warning);

        if ($warning->reported_at === null) {
            $warning->forceFill(['reported_by' => $request->user()->getKey(), 'reported_at' => now()])->save();
        }

        return to_route('admin.warnings.index')->with('status', 'Admin har fått veta om varningen.');
    }

    public function resolve(Request $request, Warning $warning): RedirectResponse
    {
        Gate::authorize('resolve', $warning);

        $warning->forceFill(['resolved_at' => now(), 'resolved_by' => $request->user()->getKey()])->save();

        return to_route('admin.warnings.index')->with('status', 'Varningen är markerad som åtgärdad.');
    }
}
