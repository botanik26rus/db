<?php

namespace App\Models\Concerns;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

trait BelongsToUser
{
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function scopeOwnedBy(Builder $query, User|int|null $user): Builder
    {
        $id = $user instanceof User ? $user->getKey() : $user;

        return $id === null
            ? $query->whereRaw('1 = 0')
            : $query->where($this->qualifyColumn('user_id'), $id);
    }
}
