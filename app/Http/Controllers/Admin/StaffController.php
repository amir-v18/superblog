<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Superblog;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class StaffController extends Controller
{
    public function index(): View
    {
        $this->authorizeStaffManagement();

        return view('admin.staff.index', [
            'staff' => User::query()
                ->with('assignedSuperblogs')
                ->withCount('superblogs')
                ->orderByRaw("CASE approval_status WHEN 'pending' THEN 0 WHEN 'approved' THEN 1 ELSE 2 END")
                ->orderBy('name')
                ->paginate(25),
            'superblogs' => Superblog::query()->orderBy('name')->orderBy('id')->get(),
        ]);
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $this->authorizeStaffManagement();

        $rules = ['action' => ['required', 'string', 'in:approve,reject,assign,promote_admin,demote_admin']];

        if ($request->input('action') === 'assign') {
            $rules['assignments'] = ['sometimes', 'array'];
            $rules['assignments.*'] = ['integer', 'distinct', 'exists:superblogs,id'];
        }

        $validated = $request->validate($rules);

        if ($validated['action'] === 'assign') {
            if ($user->is_super_admin) {
                throw ValidationException::withMessages([
                    'assignments' => 'Magasin kan bara tilldelas vanliga redaktörskonton.',
                ]);
            }

            $assignmentIds = $validated['assignments'] ?? [];
            $staffName = DB::transaction(function () use ($user, $assignmentIds): string {
                $staff = User::query()->lockForUpdate()->findOrFail($user->getKey());

                // Recheck role flags while locked so assignment edits never alter broader access.
                if ($staff->is_super_admin) {
                    throw ValidationException::withMessages([
                        'assignments' => 'Magasin kan bara tilldelas vanliga redaktörskonton.',
                    ]);
                }

                $staff->assignedSuperblogs()->sync($assignmentIds);
                // Saving an explicit assignment replaces any legacy all-Superblog access for this editor.
                $staff->has_all_superblogs_access = false;
                $staff->save();

                return $staff->name;
            });

            return to_route('admin.staff.index')->with('status', "Magasinen för {$staffName} har sparats.");
        }

        if (in_array($validated['action'], ['promote_admin', 'demote_admin'], true)) {
            return $this->changeAdminRole($request, $user, $validated['action']);
        }

        $actorId = $request->user()->getKey();
        $message = DB::transaction(function () use ($user, $validated, $actorId): string {
            $admins = User::query()
                ->where('is_super_admin', true)
                ->orderBy('id')
                ->lockForUpdate()
                ->get(['id', 'approval_status']);
            $actor = $admins->firstWhere('id', $actorId);
            abort_unless($actor && $actor->approval_status === 'approved', 403);

            $target = User::query()->lockForUpdate()->findOrFail($user->getKey());

            if ($actor->is($target)) {
                throw ValidationException::withMessages([
                    'staff' => 'Du kan inte ändra status på ditt eget konto.',
                ]);
            }

            if ($target->is_super_admin) {
                throw ValidationException::withMessages([
                    'staff' => 'Godkännandestatus för en administratör kan inte ändras här.',
                ]);
            }

            $target->approval_status = $validated['action'] === 'approve' ? 'approved' : 'rejected';
            $target->save();

            return $validated['action'] === 'approve'
                ? "{$target->name} har godkänts."
                : "{$target->name} har avvisats.";
        });

        return to_route('admin.staff.index')->with('status', $message);
    }

    private function changeAdminRole(Request $request, User $user, string $action): RedirectResponse
    {
        $actorId = $request->user()->getKey();

        if ($action === 'demote_admin' && $actorId === $user->getKey()) {
            throw ValidationException::withMessages([
                'staff' => 'Du kan inte ta bort din egen administratörsbehörighet.',
            ]);
        }

        $message = DB::transaction(function () use ($user, $action, $actorId): string {
            // Locking the admin set serializes simultaneous role changes without relying on a migrations-table row.
            $admins = User::query()
                ->where('is_super_admin', true)
                ->orderBy('id')
                ->lockForUpdate()
                ->get(['id', 'approval_status']);

            $actor = $admins->firstWhere('id', $actorId);
            abort_unless($actor && $actor->approval_status === 'approved', 403);

            $target = User::query()->lockForUpdate()->findOrFail($user->getKey());

            if ($action === 'promote_admin') {
                if ($target->is_super_admin || $target->approval_status !== 'approved') {
                    throw ValidationException::withMessages([
                        'staff' => 'Bara godkända redaktörer kan bli administratörer.',
                    ]);
                }

                $target->is_super_admin = true;
                $target->save();

                return "{$target->name} är nu administratör.";
            }

            if (! $target->is_super_admin) {
                throw ValidationException::withMessages([
                    'staff' => 'Kontot är inte en administratör.',
                ]);
            }

            if ($admins->count() <= 1) {
                throw ValidationException::withMessages([
                    'staff' => 'Den sista administratören kan inte göras till redaktör.',
                ]);
            }

            $target->is_super_admin = false;
            $target->save();

            return "{$target->name} är nu redaktör.";
        });

        return to_route('admin.staff.index')->with('status', $message);
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        $this->authorizeStaffManagement();

        $name = DB::transaction(function () use ($request, $user): string {
            $target = User::query()->lockForUpdate()->findOrFail($user->getKey());
            $this->ensureAccountCanBeDeleted($request, $target);

            $target->assignedSuperblogs()->detach();

            if (config('session.driver') === 'database') {
                DB::connection(config('session.connection'))
                    ->table(config('session.table', 'sessions'))
                    ->where('user_id', $target->getKey())
                    ->delete();
            }

            DB::table('password_reset_tokens')->where('email', $target->email)->delete();

            $name = $target->name;
            $target->delete();

            return $name;
        });

        return to_route('admin.staff.index')->with('status', "Kontot för {$name} har tagits bort permanent.");
    }

    public function confirmDeletion(Request $request, User $user): View
    {
        $this->authorizeStaffManagement();
        $this->ensureAccountCanBeDeleted($request, $user);

        return view('admin.staff.delete', ['user' => $user]);
    }

    private function ensureAccountCanBeDeleted(Request $request, User $user): void
    {
        if ($request->user()->is($user)) {
            throw ValidationException::withMessages([
                'staff' => 'Du kan inte ta bort ditt eget konto.',
            ]);
        }

        if ($user->is_super_admin) {
            throw ValidationException::withMessages([
                'staff' => 'Administratörskonton kan inte tas bort under Personal.',
            ]);
        }

        if ($user->superblogs()->exists()) {
            throw ValidationException::withMessages([
                'staff' => 'Kontot äger ett eller flera magasin. Flytta ägarskapet innan du tar bort kontot.',
            ]);
        }
    }

    private function authorizeStaffManagement(): void
    {
        Gate::authorize('manage-staff');
    }
}
