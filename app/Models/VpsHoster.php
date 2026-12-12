<?php

namespace App\Models;

use App\Models\Concerns\BelongsToUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\{BelongsTo, HasMany};
use Illuminate\Validation\ValidationException;

class VpsHoster extends Model
{
    use BelongsToUser;

    public const TEMPLATES = ['reg.ru'=>'REG.RU','timeweb.com'=>'Timeweb','beget.com'=>'Beget','selectel.ru'=>'Selectel','firstvds.ru'=>'FirstVDS','hetzner.com'=>'Hetzner','digitalocean.com'=>'DigitalOcean','ovhcloud.com'=>'OVHcloud','fastvps.ru'=>'FastVPS','cloud.ru'=>'Cloud.ru','ruvds.com'=>'RUVDS','sprinthost.ru'=>'Спринтхост'];

    protected $fillable = ['name', 'website', 'email_account_id', 'login', 'password'];
    protected $hidden = ['password'];

    protected function casts(): array { return ['password' => 'encrypted']; }

    protected static function booted(): void
    {
        static::saving(function (self $hoster): void {
            if ($hoster->exists && $hoster->isDirty('user_id')) {
                throw ValidationException::withMessages(['user_id' => 'Владелец не изменяется.']);
            }
            if ($hoster->email_account_id !== null && ! EmailAccount::query()->ownedBy($hoster->user_id)->whereKey($hoster->email_account_id)->exists()) {
                throw ValidationException::withMessages(['email_account_id' => 'Выберите собственную учётную запись почты.']);
            }
        });
    }

    public function emailAccount(): BelongsTo { return $this->belongsTo(EmailAccount::class); }
    public function servers(): HasMany { return $this->hasMany(VpsServer::class); }
    public function websites(): \Illuminate\Database\Eloquent\Relations\HasMany { return $this->hasMany(Website::class, 'vps_hoster_id'); }
}
