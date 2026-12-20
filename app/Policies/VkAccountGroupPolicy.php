<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class VkAccountGroupPolicy extends OwnedRecordPolicy
{
    public function view(User $user, Model $record): bool
    {
        return parent::view($user, $record) && $record->account()->withTrashed()->ownedBy($user)->exists();
    }
    public function create(User $user): bool { return false; }
    public function update(User $user, Model $record): bool { return false; }
    public function delete(User $user, Model $record): bool { return false; }
    public function deleteAny(User $user): bool { return false; }
    public function restore(User $user, Model $record): bool { return false; }
    public function restoreAny(User $user): bool { return false; }
    public function forceDelete(User $user, Model $record): bool { return false; }
    public function forceDeleteAny(User $user): bool { return false; }
}
