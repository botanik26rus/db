<?php
namespace App\Models;

use App\Models\Concerns\BelongsToUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\ValidationException;

class OkAccountToken extends Model
{
    use BelongsToUser;
    protected $table = 'ok_account_tokens';
    protected $guarded = ['id','user_id','source','status','checked_at','check_error','is_primary'];
    protected $hidden = ['access_token','refresh_token','session_secret_key'];
    protected $casts = ['access_token'=>'encrypted','refresh_token'=>'encrypted','session_secret_key'=>'encrypted','checked_at'=>'datetime','expires_at'=>'datetime','is_primary'=>'boolean'];
    public const STATUSES = ['valid'=>'Валиден','invalid'=>'Невалиден','mismatch'=>'Другой аккаунт','error'=>'Ошибка API','missing'=>'Не хватает данных для проверки','missing_identity'=>'Не указан OK ID'];
    public const CHECK_ERRORS = [
        'missing_application'=>'Не выбрано приложение',
        'missing_access_token'=>'Не сохранён Access token',
        'missing_application_key'=>'Не задан публичный ключ приложения',
        'missing_signing_key'=>'Нет секретного ключа для подписи',
        'secret_decryption'=>'Не удалось расшифровать секрет',
    ];
    public function statusLabel(): string
    {
        if ($this->status === 'missing') {
            return self::CHECK_ERRORS[$this->check_error] ?? ($this->ok_application_id === null
                ? self::CHECK_ERRORS['missing_application'] : self::STATUSES['missing']);
        }
        if ($this->status === 'error' && $this->check_error === 'secret_decryption') {
            return self::CHECK_ERRORS['secret_decryption'];
        }
        return self::STATUSES[$this->status] ?? 'Не проверен';
    }
    public const SOURCES = ['legacy'=>'Перенесённый','manual'=>'Вручную','oauth'=>'OAuth OK'];
    protected static function booted(): void
    {
        static::saving(function (self $record) {
            if (!OkAccount::withTrashed()->ownedBy($record->user_id)->whereKey($record->ok_account_id)->exists() ||
                ($record->ok_application_id !== null && !OkApplication::query()->ownedBy($record->user_id)->whereKey($record->ok_application_id)->exists())) {
                throw ValidationException::withMessages(['ok_account_id'=>'Аккаунт и приложение должны принадлежать владельцу токена.']);
            }
            if ($record->exists && $record->isDirty(['ok_account_id','ok_application_id','access_token','refresh_token','session_secret_key'])) {
                $record->forceFill(['status'=>null,'checked_at'=>null,'check_error'=>null,'is_primary'=>null]);
            }
        });
    }
    public function account(): BelongsTo { return $this->belongsTo(OkAccount::class,'ok_account_id')->withTrashed(); }
    public function application(): BelongsTo { return $this->belongsTo(OkApplication::class,'ok_application_id'); }
}
