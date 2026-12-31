<?php

namespace App\Policies;

class TelegramAccountPolicy extends OwnedRecordPolicy
{
    public function delete(\App\Models\User $user, \Illuminate\Database\Eloquent\Model $record): bool
    {
        return parent::delete($user,$record) && !$record->bots()->exists() && !$record->mtprotoSession()->exists();
    }
}
