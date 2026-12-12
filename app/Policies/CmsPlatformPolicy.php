<?php

namespace App\Policies;

use App\Models\CmsPlatform;
use App\Models\User;

class CmsPlatformPolicy
{
    public function viewAny(User $user): bool { return true; }
    public function view(User $user, CmsPlatform $record): bool { return true; }
    public function create(User $user): bool { return $user->isSuperAdmin(); }
    public function update(User $user, CmsPlatform $record): bool { return $user->isSuperAdmin(); }
    public function delete(User $user, CmsPlatform $record): bool
    {
        return $user->isSuperAdmin() && ! $record->websites()->exists();
    }
    public function deleteAny(User $user): bool { return false; }
    public function forceDeleteAny(User $user): bool { return false; }
    public function replicate(User $user, CmsPlatform $record): bool { return false; }
    public function reorder(User $user): bool { return false; }
}
