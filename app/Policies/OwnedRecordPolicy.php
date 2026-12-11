<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

abstract class OwnedRecordPolicy
{
    public function viewAny(User $user): bool { return true; }
    public function create(User $user): bool { return true; }
    public function view(User $user, Model $record): bool { return $this->owns($user, $record); }
    public function update(User $user, Model $record): bool { return $this->owns($user, $record); }
    public function delete(User $user, Model $record): bool { return $this->owns($user, $record); }
    public function deleteAny(User $user): bool { return true; }
    public function restore(User $user, Model $record): bool { return $this->owns($user, $record); }
    public function restoreAny(User $user): bool { return true; }
    public function forceDelete(User $user, Model $record): bool { return $this->owns($user, $record); }
    public function forceDeleteAny(User $user): bool { return true; }
    public function replicate(User $user, Model $record): bool { return false; }
    public function reorder(User $user): bool { return false; }

    private function owns(User $user, Model $record): bool
    {
        return $record->user_id !== null && (string) $record->user_id === (string) $user->getKey();
    }
}
