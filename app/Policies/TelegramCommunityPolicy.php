<?php

namespace App\Policies;

use App\Models\User;

class TelegramCommunityPolicy extends OwnedRecordPolicy
{
    public function create(User $user): bool { return false; }
}
