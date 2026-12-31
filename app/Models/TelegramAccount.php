<?php

namespace App\Models;

use App\Models\Concerns\BelongsToUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\{BelongsTo, HasMany, HasOne};
use Illuminate\Validation\ValidationException;

class TelegramAccount extends Model
{
    use BelongsToUser;

    protected $fillable = ['phone_number_id', 'email_account_id', 'name', 'username', 'telegram_id', 'cloud_password', 'local_passcode', 'notes'];
    protected $hidden = ['cloud_password', 'local_passcode'];
    protected $casts = ['cloud_password' => 'encrypted', 'local_passcode' => 'encrypted', 'is_premium'=>'boolean'];

    protected static function booted(): void
    {
        static::saving(function (self $account): void {
            if ($account->exists && $account->isDirty('user_id')) {
                throw ValidationException::withMessages(['user_id' => 'Владелец записи не изменяется.']);
            }
            if ($account->exists && $account->isDirty(['phone_number_id','telegram_id']) && $account->mtprotoSession()->exists()) {
                // Filling a previously unknown Telegram ID after verified sign-in is allowed.
                $session = $account->mtprotoSession()->first()?->state;
                if ($account->isDirty('phone_number_id') || (string)$account->telegram_id !== (string)($session['id'] ?? '')) {
                    throw ValidationException::withMessages(['phone_number_id'=>'Сначала завершите сессию Telegram.']);
                }
            }
            if ($account->phone_number_id !== null && !PhoneNumber::query()->ownedBy($account->user_id)->whereNotNull('number')->where('type', '!=', 'adapter')->whereKey($account->phone_number_id)->exists()) {
                throw ValidationException::withMessages(['phone_number_id' => 'Выберите собственный действительный номер телефона.']);
            }
            if ($account->email_account_id !== null && !EmailAccount::query()->ownedBy($account->user_id)->whereKey($account->email_account_id)->exists()) {
                throw ValidationException::withMessages(['email_account_id' => 'Выберите собственный почтовый ящик.']);
            }
            if ($account->username !== null) {
                $account->username = ltrim((string)$account->username, '@');
                if (!preg_match('/^[A-Za-z0-9_]{1,64}$/D', $account->username)) {
                    throw ValidationException::withMessages(['username' => 'Укажите корректное имя пользователя Telegram.']);
                }
            }
            if ($account->telegram_id !== null && !preg_match('/^[1-9][0-9]{0,17}$/D', (string)$account->telegram_id)) {
                throw ValidationException::withMessages(['telegram_id' => 'Укажите числовой Telegram ID.']);
            }
        });
        static::deleting(function (self $account): void {
            if ($account->mtprotoSession()->exists()) throw ValidationException::withMessages(['telegram_account_id'=>'Сначала завершите или удалите локальную сессию Telegram.']);
            if ($account->bots()->exists()) throw ValidationException::withMessages(['telegram_account_id' => 'Сначала перенесите или удалите связанные записи ботов.']);
        });
    }

    public function phoneNumber(): BelongsTo { return $this->belongsTo(PhoneNumber::class); }
    public function emailAccount(): BelongsTo { return $this->belongsTo(EmailAccount::class); }
    public function mtprotoSession(): HasOne { return $this->hasOne(TelegramAccountSession::class); }
    public function communities(): HasMany { return $this->hasMany(TelegramCommunity::class); }
    public function bots(): HasMany { return $this->hasMany(TelegramBot::class); }
}
