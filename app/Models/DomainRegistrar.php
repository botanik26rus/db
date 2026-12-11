<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DomainRegistrar extends Model
{
    protected $fillable = ['name', 'website', 'api_driver'];

    protected static function booted(): void
    {
        static::saving(function (self $registrar): void {
            if ($registrar->api_driver !== null && ! array_key_exists($registrar->api_driver, \App\Services\Registrars\RegistrarDrivers::options())) {
                throw \Illuminate\Validation\ValidationException::withMessages(['api_driver' => 'Неизвестный обработчик API.']);
            }
            if ($registrar->exists && $registrar->isDirty('api_driver') && $registrar->accounts()->exists()) {
                throw \Illuminate\Validation\ValidationException::withMessages(['api_driver' => 'Нельзя менять обработчик, пока есть API-подключения.']);
            }
        });
    }

    public function accounts(): HasMany
    {
        return $this->hasMany(RegistrarAccount::class);
    }

    public function domains(): HasMany
    {
        return $this->hasMany(Domain::class);
    }
}
