<?php

namespace App\Models;

use App\Models\Concerns\BelongsToUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\ValidationException;

class TelegramBot extends Model
{
    use BelongsToUser;

    protected $fillable = ['telegram_account_id', 'label', 'bot_token', 'notes'];
    protected $hidden = ['bot_token'];
    protected $casts = ['bot_token' => 'encrypted', 'checked_at' => 'datetime'];
    public const STATUSES = [
        'valid' => 'Токен действителен',
        'invalid' => 'Токен отклонён',
        'error' => 'API недоступен / некорректный ответ',
        'missing' => 'Нет токена',
        'duplicate' => 'Этот бот уже сохранён',
    ];
    public const PROFILE_FIELDS = ['bot_id', 'name', 'username', 'description', 'short_description'];

    public static function validToken(#[\SensitiveParameter] mixed $token): bool
    {
        return is_string($token) && preg_match('/^[1-9][0-9]{0,19}:[A-Za-z0-9_-]{1,200}$/D', $token) === 1;
    }

    protected static function booted(): void
    {
        static::saving(function (self $bot): void {
            if ($bot->exists && $bot->isDirty('user_id')) {
                throw ValidationException::withMessages(['user_id' => 'Владелец записи не изменяется.']);
            }
            if (!TelegramAccount::query()->ownedBy($bot->user_id)->whereKey($bot->telegram_account_id)->exists()) {
                throw ValidationException::withMessages(['telegram_account_id' => 'Выберите собственный Telegram-аккаунт.']);
            }
            if ($bot->isDirty('bot_token') && $bot->bot_token !== null && !self::validToken($bot->bot_token)) {
                throw ValidationException::withMessages(['bot_token' => 'Некорректный формат токена BotFather.']);
            }
            // Restores may contain the last known public profile without a token.
            if ($bot->exists && $bot->isDirty('bot_token')) {
                $sameIdentity = $bot->bot_id !== null && self::validToken($bot->bot_token) && (string)$bot->bot_id === explode(':',$bot->bot_token,2)[0];
                $bot->forceFill(array_fill_keys($sameIdentity ? ['api_status','checked_at'] : [...self::PROFILE_FIELDS, 'api_status', 'checked_at'], null));
            }
        });
    }

    public function account(): BelongsTo { return $this->belongsTo(TelegramAccount::class, 'telegram_account_id'); }
    public function statusLabel(): string { return self::STATUSES[$this->api_status] ?? 'Не проверен'; }
}
