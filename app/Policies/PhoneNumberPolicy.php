<?php

namespace App\Policies;

class PhoneNumberPolicy extends OwnedRecordPolicy
{
    public function delete(\App\Models\User $user, \Illuminate\Database\Eloquent\Model $record): bool
    {
        return parent::delete($user,$record) && !$record->telegramAccounts()->exists();
    }
}
