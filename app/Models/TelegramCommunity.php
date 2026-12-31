<?php

namespace App\Models;

use App\Models\Concerns\BelongsToUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\ValidationException;

class TelegramCommunity extends Model
{
    use BelongsToUser;
    protected $fillable = ['notes'];
    protected $casts = ['synced_at'=>'datetime'];
    public const KINDS = ['channel'=>'Канал','group'=>'Группа'];
    public const ROLES = ['owner'=>'Владелец','admin'=>'Администратор','member'=>'Участник'];

    protected static function booted(): void
    {
        static::saving(function (self $row): void {
            if ($row->exists && $row->isDirty(['user_id','telegram_account_id','peer_kind','peer_id'])) throw ValidationException::withMessages(['community'=>'Связь сообщества неизменяема.']);
            if (!TelegramAccount::query()->ownedBy($row->user_id)->whereKey($row->telegram_account_id)->exists()) throw ValidationException::withMessages(['telegram_account_id'=>'Недопустимый аккаунт.']);
        });
    }

    public function account(): BelongsTo { return $this->belongsTo(TelegramAccount::class,'telegram_account_id'); }
}
