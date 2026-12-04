<?php

namespace App\Policies;

use App\Models\User;
use App\Models\Warning;

class WarningPolicy
{
    public function view(User $user, Warning $warning): bool
    {
        // Service-wide warnings have no magazine and are for admins only.
        return $warning->superblog
            ? $user->canAccessSuperblog($warning->superblog)
            : $user->canAccessAdmin() && $user->is_super_admin === true;
    }

    /** "Meddela admin": staff who can see the warning flag it for admins. */
    public function report(User $user, Warning $warning): bool
    {
        return $warning->resolved_at === null && $this->view($user, $warning);
    }

    /** "Åtgärdad": only admins close warnings by hand. */
    public function resolve(User $user, Warning $warning): bool
    {
        return $warning->resolved_at === null && $user->canAccessAdmin() && $user->is_super_admin === true;
    }
}
