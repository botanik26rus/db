<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class VpsHosterPolicy extends OwnedRecordPolicy
{
    public function delete(User $user, Model $record): bool
    {
        return parent::delete($user, $record) && ! $record->servers()->exists() && ! $record->websites()->exists();
    }
}
