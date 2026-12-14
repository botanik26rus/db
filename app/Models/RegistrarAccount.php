<?php

namespace App\Models;

use App\Models\Concerns\BelongsToUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\ValidationException;

class RegistrarAccount extends Model
{
    use BelongsToUser;

    protected $fillable = ['domain_registrar_id', 'label', 'credentials'];
    protected $hidden = ['credentials', 'browser_password'];

    protected function casts(): array
    {
        return ['credentials' => 'encrypted:array', 'browser_password' => 'encrypted'];
    }

    protected static function booted(): void
    {
        static::updating(function (self $account): void {
            if ($account->isDirty(['user_id', 'domain_registrar_id'])) {
                throw ValidationException::withMessages(['domain_registrar_id' => 'Владелец и регистратор существующего подключения не изменяются.']);
            }
        });
    }

    public function registrar(): BelongsTo
    {
        return $this->belongsTo(DomainRegistrar::class, 'domain_registrar_id');
    }

    public function domains(): HasMany
    {
        return $this->hasMany(Domain::class);
    }
}
