<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class RegistrarAccountPolicy extends OwnedRecordPolicy
{
    public function delete(User $user, Model $record): bool
    {
        return parent::delete($user, $record) && ! $record->domains()->exists();
    }

    public function deleteAny(User $user): bool { return false; }
    public function forceDeleteAny(User $user): bool { return false; }
}
