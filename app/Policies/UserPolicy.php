<?php

namespace App\Policies;

use App\Models\User;

class UserPolicy
{
    public function viewAny(User $user): bool { return $user->isSuperAdmin(); }
    public function view(User $user, User $record): bool { return $user->isSuperAdmin(); }
    public function create(User $user): bool { return $user->isSuperAdmin(); }
    // No password resets for other people or destructive user management in this stage.
    public function update(User $user, User $record): bool { return false; }
    public function delete(User $user, User $record): bool { return false; }
    public function deleteAny(User $user): bool { return false; }
    public function replicate(User $user, User $record): bool { return false; }
    public function reorder(User $user): bool { return false; }
}
