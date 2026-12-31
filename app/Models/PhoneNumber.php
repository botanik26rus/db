<?php

namespace App\Models;

use App\Models\Concerns\BelongsToUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Casts\Attribute;
use App\Support\PhoneNumber as Number;
use Illuminate\Database\Eloquent\Relations\{BelongsTo, HasMany};
use Illuminate\Validation\ValidationException;

class PhoneNumber extends Model
{
    use BelongsToUser;

    public const TYPES = [
        'unknown' => 'Не указан',
        'physical' => 'Физическая SIM',
        'esim' => 'eSIM-профиль',
        'virtual' => 'Виртуальная SIM / номер',
        'adapter' => 'Адаптер eSIM',
    ];

    protected $attributes = ['type' => 'unknown'];
    protected $fillable = ['type','number','description','mobile_device_slot_id','adapter_id','operator','contract_number','contract_signed_on','cabinet_url','password','person_id'];
    protected $hidden = ['password'];
    protected function casts(): array { return ['password' => 'encrypted', 'contract_signed_on' => 'immutable_date']; }

    protected static function booted(): void
    {
        static::deleting(function (self $sim): void {
            if ($sim->telegramAccounts()->exists()) self::invalid('number', 'Номер привязан к Telegram-аккаунту; сначала перенесите аккаунт на другой номер.');
        });
        static::saving(function (self $sim): void {
            if ($sim->exists && $sim->isDirty('user_id')) self::invalid('user_id', 'Владелец записи не изменяется.');
            if (! array_key_exists($sim->type ?? '', self::TYPES)) self::invalid('type', 'Выберите тип SIM.');
            foreach (['person_id'=>Person::class, 'mobile_device_slot_id'=>MobileDeviceSlot::class] as $field => $model) {
                if ($sim->$field !== null && ! $model::query()->ownedBy($sim->user_id)->whereKey($sim->$field)->exists()) {
                    self::invalid($field, 'Выберите собственную запись.');
                }
            }
            if ($sim->adapter_id !== null) {
                if ($sim->type !== 'esim' || $sim->mobile_device_slot_id !== null || ($sim->exists && (string) $sim->adapter_id === (string) $sim->id) ||
                    ! self::query()->ownedBy($sim->user_id)->where('type', 'adapter')->whereKey($sim->adapter_id)->exists()) {
                    self::invalid('adapter_id', 'Профиль eSIM может быть привязан только к своему адаптеру, без отдельного слота.');
                }
            }
            if (in_array($sim->type, ['virtual','unknown'], true) && $sim->mobile_device_slot_id !== null) self::invalid('mobile_device_slot_id', 'Для виртуального или неклассифицированного номера слот не назначается.');
            if (in_array($sim->type, ['virtual','unknown'], true) && $sim->number === null) self::invalid('number', 'Укажите номер телефона.');
            if ($sim->type === 'adapter' && ($sim->number !== null || $sim->adapter_id !== null)) self::invalid('number', 'Номер телефона указывается в профиле eSIM, не в адаптере.');
            if ($sim->type === 'adapter' && trim((string) $sim->description) === '') self::invalid('description', 'Укажите название адаптера.');
            if ($sim->exists && $sim->isDirty(['number','type']) && ($sim->number === null || $sim->type === 'adapter') && $sim->vkAccounts()->withTrashed()->exists()) {
                self::invalid('number', 'Сначала отвяжите аккаунты ВКонтакте от этого номера (включая корзину).');
            }
            if ($sim->exists && $sim->isDirty(['number','type']) && ($sim->number === null || $sim->type === 'adapter') && $sim->telegramAccounts()->exists()) {
                self::invalid('number', 'Сначала перенесите Telegram-аккаунт на другой номер.');
            }
            if ($sim->exists && $sim->isDirty('number') && $sim->telegramAccounts()->whereHas('mtprotoSession')->exists()) {
                self::invalid('number', 'Сначала завершите сессию Telegram для этого номера.');
            }
            if ($sim->exists && $sim->isDirty('type') && $sim->type !== 'adapter' && $sim->profiles()->exists()) self::invalid('type', 'Сначала отвяжите профили eSIM.');
            if ($sim->mobile_device_slot_id !== null && self::query()->where('mobile_device_slot_id', $sim->mobile_device_slot_id)->when($sim->exists, fn ($q) => $q->whereKeyNot($sim->id))->exists()) self::invalid('mobile_device_slot_id', 'Этот слот уже занят.');
            if ($sim->cabinet_url !== null && (! is_string($sim->cabinet_url) || ! filter_var($sim->cabinet_url, FILTER_VALIDATE_URL) || ! preg_match('~^https?://~i', $sim->cabinet_url))) self::invalid('cabinet_url', 'Укажите корректный HTTP(S)-адрес.');
        });
    }

    private static function invalid(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }

    protected function number(): Attribute
    {
        return Attribute::make(set: function (?string $value): ?string {
            if ($value === null || trim($value) === '') return null;
            return Number::normalize($value) ?? throw ValidationException::withMessages([
                'number' => 'Введите номер в международном формате, например +79001234567.',
            ]);
        });
    }
    public function person(): BelongsTo { return $this->belongsTo(Person::class); }
    public function slot(): BelongsTo { return $this->belongsTo(MobileDeviceSlot::class, 'mobile_device_slot_id'); }
    public function adapter(): BelongsTo { return $this->belongsTo(self::class, 'adapter_id'); }
    public function telegramAccounts(): HasMany { return $this->hasMany(TelegramAccount::class); }
    public function vkAccounts(): HasMany { return $this->hasMany(VkAccount::class); }
    public function profiles(): HasMany { return $this->hasMany(self::class, 'adapter_id'); }

    public function placementLabel(): string
    {
        $slot = $this->adapter_id !== null ? $this->adapter?->slot : $this->slot;
        if ($this->type === 'virtual') return 'Виртуальный номер';
        $location = $slot ? ($slot->device?->name ?? 'Телефон').' · слот '.$slot->slot_number : 'Не установлен';
        return $this->adapter_id !== null ? $location.' · '.$this->adapter?->description : $location;
    }
}
