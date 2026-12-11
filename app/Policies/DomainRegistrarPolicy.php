<?php

namespace App\Policies;

use App\Models\DomainRegistrar;
use App\Models\User;

class DomainRegistrarPolicy
{
    public function viewAny(User $user): bool { return true; }
    public function view(User $user, DomainRegistrar $record): bool { return true; }
    public function create(User $user): bool { return $user->isSuperAdmin(); }
    public function update(User $user, DomainRegistrar $record): bool { return $user->isSuperAdmin(); }
    public function delete(User $user, DomainRegistrar $record): bool
    {
        return $user->isSuperAdmin() && ! $record->domains()->exists() && ! $record->accounts()->exists();
    }
    public function deleteAny(User $user): bool { return false; }
    public function forceDeleteAny(User $user): bool { return false; }
    public function replicate(User $user, DomainRegistrar $record): bool { return false; }
    public function reorder(User $user): bool { return false; }
}
