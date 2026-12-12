<?php

namespace App\Models;

use App\Models\Concerns\BelongsToUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\{BelongsTo, HasOne};
use Illuminate\Validation\ValidationException;

class MobileDeviceSlot extends Model
{
    use BelongsToUser;

    protected $fillable = ['slot_number', 'imei'];
    protected function casts(): array { return ['slot_number' => 'integer']; }

    protected static function booted(): void
    {
        static::saving(function (self $slot): void {
            if (($slot->exists && $slot->isDirty(['user_id', 'mobile_device_id'])) ||
                ! MobileDevice::query()->ownedBy($slot->user_id)->whereKey($slot->mobile_device_id)->exists()) {
                throw ValidationException::withMessages(['mobile_device_id' => 'Выберите собственный телефон.']);
            }
            $raw = $slot->getAttributes()['slot_number'] ?? null;
            if ((! is_int($raw) && ! is_string($raw)) || ! preg_match('/^[1-9][0-9]{0,4}$/D', (string) $raw) || (int) $raw > 65535) {
                throw ValidationException::withMessages(['slot_number' => 'Номер слота должен быть целым числом от 1 до 65535.']);
            }
            if ($slot->imei !== null) {
                $slot->imei = preg_replace('/\s+/', '', trim((string) $slot->imei));
                if ($slot->imei === '') $slot->imei = null;
                if ($slot->imei !== null && ! preg_match('/^[0-9]{15}$/D', $slot->imei)) {
                    throw ValidationException::withMessages(['imei' => 'IMEI должен содержать 15 цифр.']);
                }
            }
        });
    }

    public function device(): BelongsTo { return $this->belongsTo(MobileDevice::class, 'mobile_device_id'); }
    public function simCard(): HasOne { return $this->hasOne(PhoneNumber::class); }
}
