<?php

namespace App\Models;

use App\Models\Concerns\BelongsToUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\ValidationException;

class VkAccount extends Model
{
    use HasFactory, SoftDeletes, BelongsToUser;

    // Владелец назначается сервером через отношение, не через данные формы.
    protected $guarded = ['id', 'user_id'];

    protected $attributes = ['friend_token_policy'=>'auto','stats_auto_enabled'=>true];

    protected $hidden = ['pass', 'token'];

    public const MONITOR_FIELDS = ['token_status','token_checked_at','token_error','stats_checked_at','stats_attempted_at','stats_error','vk_last_seen_at','vk_online','vk_screen_name','vk_profile_status','vk_photo_url'];
    public const TOKEN_LABELS = ['valid'=>'Валиден','invalid'=>'Невалиден','mismatch'=>'Другой аккаунт','error'=>'Ошибка проверки','missing'=>'Нет токена'];

    public function setVkPhotoUrlAttribute(mixed $value): void
    {
        $this->attributes['vk_photo_url'] = is_string($value) && strlen($value) <= 2048
            && filter_var($value,FILTER_VALIDATE_URL) && parse_url($value,PHP_URL_SCHEME) === 'https'
            && parse_url($value,PHP_URL_USER) === null ? $value : null;
    }

    protected static function booted(): void
    {
        static::saving(function (self $account): void {
            // This local inventory relationship is independent of VK login and mobile verification.
            if ($account->phone_number_id !== null && (!$account->exists || $account->isDirty(['phone_number_id','user_id']))) {
                if (!PhoneNumber::query()->ownedBy($account->user_id)->whereNotNull('number')->where('type','!=','adapter')->whereKey($account->phone_number_id)->exists()) {
                    throw ValidationException::withMessages(['phone_number_id'=>'Выберите собственную SIM / номер с указанным телефоном.']);
                }
            }
            if ($account->exists && $account->isDirty(['token','vkid'])) {
                $account->forceFill(array_fill_keys(self::MONITOR_FIELDS, null) + ['check_token'=>false]);
                if ($account->isDirty('vkid')) $account->groups_synced_at = null;
            }
        });
        static::updated(function (self $account): void {
            if ($account->wasChanged('vkid')) $account->groups()->ownedBy($account->user_id)->delete();
        });
    }

    public function profileUrl(): ?string
    {
        $id = trim((string)$this->vkid);
        // Use only canonical VK URLs: numeric IDs, id123 and safe short addresses.
        if (preg_match('/^[1-9][0-9]{0,17}$/D', $id)) $id = 'id'.$id;
        if (!preg_match('/^[A-Za-z0-9_][A-Za-z0-9_.-]{0,254}$/D', $id)) return null;
        return 'https://vk.com/'.$id;
    }

    public function phoneNumber(): BelongsTo { return $this->belongsTo(PhoneNumber::class); }

    public function groups(): \Illuminate\Database\Eloquent\Relations\HasMany { return $this->hasMany(VkAccountGroup::class); }
    public function oauthTokens(): \Illuminate\Database\Eloquent\Relations\HasMany { return $this->hasMany(VkAccountToken::class); }
    public function primaryOauthToken(): ?VkAccountToken
    {
        return $this->oauthTokens()->ownedBy($this->user_id)->where('is_primary',true)
            ->whereHas('application',fn ($q) => $q->ownedBy($this->user_id))->first();
    }
    public function monitoringToken(?VkAccountToken $primary): ?string { return $primary ? $primary->access_token : $this->token; }
    // Указываем Laravel, какие поля нужно автоматически превращать в типы PHP
    protected $casts = [
        'check_token' => 'boolean',
        'stats_auto_enabled' => 'boolean',
        'groups_synced_at' => 'datetime',
        'token_checked_at' => 'datetime', 'stats_checked_at' => 'datetime', 'stats_attempted_at' => 'datetime',
        'vk_last_seen_at' => 'datetime', 'vk_online' => 'boolean',
        'mobile' => 'boolean',
        'eros_rew' => 'boolean',
        'friendsget' => 'integer',
        'followers' => 'integer',
        'mess' => 'integer',
    ];
}
