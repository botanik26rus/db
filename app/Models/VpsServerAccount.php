<?php

namespace App\Models;

use App\Models\Concerns\BelongsToUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\ValidationException;

class VpsServerAccount extends Model
{
    use BelongsToUser;

    protected $fillable = ['login', 'password'];
    protected $hidden = ['password'];
    protected function casts(): array { return ['password' => 'encrypted']; }

    protected static function booted(): void
    {
        static::saving(function (self $account): void {
            if (($account->exists && $account->isDirty(['user_id', 'vps_server_id'])) || ! VpsServer::query()->ownedBy($account->user_id)->whereKey($account->vps_server_id)->exists()) {
                throw ValidationException::withMessages(['vps_server_id' => 'Выберите собственный сервер.']);
            }
        });
    }

    public function server(): BelongsTo { return $this->belongsTo(VpsServer::class, 'vps_server_id'); }
}
