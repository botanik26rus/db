<?php

namespace App\Models;

use App\Models\Concerns\BelongsToUser;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MobileDevice extends Model
{
    use BelongsToUser;

    protected $fillable = ['name', 'notes'];

    protected static function booted(): void
    {
        static::saving(function (self $device): void {
            if ($device->exists && $device->isDirty('user_id')) {
                throw ValidationException::withMessages(['user_id' => 'Владелец записи не изменяется.']);
            }
        });
    }

    public function slots(): HasMany { return $this->hasMany(MobileDeviceSlot::class); }

    /** New inventory records start with slot 1. Restore uses explicit exported slots instead. */
    public static function createWithDefaultSlot(User $owner, array $data): self
    {
        return DB::transaction(function () use ($owner, $data): self {
            $device = $owner->mobileDevices()->create($data);
            $slot = $device->slots()->make(['slot_number' => 1]);
            $slot->user_id = $owner->id;
            $slot->save();
            return $device;
        });
    }
}
