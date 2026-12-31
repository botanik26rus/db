<?php

namespace App\Models;

use App\Models\Concerns\BelongsToUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\ValidationException;

class TelegramAccountSession extends Model
{
    use BelongsToUser;

    protected $guarded = ['id','user_id','telegram_account_id'];
    protected $hidden = ['state'];
    protected $casts = ['state'=>'encrypted:array'];

    protected static function booted(): void
    {
        static::saving(function (self $session): void {
            if ($session->exists && $session->isDirty(['user_id','telegram_account_id'])) {
                throw ValidationException::withMessages(['session'=>'Нельзя изменить владельца сессии.']);
            }
            if (!TelegramAccount::query()->ownedBy($session->user_id)->whereKey($session->telegram_account_id)->exists()) {
                throw ValidationException::withMessages(['session'=>'Недопустимый аккаунт сессии.']);
            }
        });
    }

    public function account(): BelongsTo { return $this->belongsTo(TelegramAccount::class,'telegram_account_id'); }
}
