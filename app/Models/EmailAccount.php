<?php

namespace App\Models;

use App\Models\Concerns\BelongsToUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\{BelongsTo, HasMany};
use Illuminate\Validation\ValidationException;

class EmailAccount extends Model
{
    use BelongsToUser;

    protected $fillable = ['login', 'password', 'email_domain_id'];
    protected $hidden = ['password'];

    public function telegramAccounts(): HasMany { return $this->hasMany(TelegramAccount::class); }
    public function vpsHosters(): HasMany { return $this->hasMany(VpsHoster::class); }
    public function websiteAccounts(): HasMany { return $this->hasMany(WebsiteAccount::class); }

    public function emailDomain(): BelongsTo { return $this->belongsTo(EmailDomain::class); }

    protected static function booted(): void
    {
        static::saving(function (self $account): void {
            if ($account->exists && $account->isDirty('login') && !$account->isDirty('hestia_status')) $account->hestia_status = null;
            if ($account->email_domain_id === null) return; // legacy addresses remain usable
            $domain = EmailDomain::query()->ownedBy($account->user_id)->find($account->email_domain_id);
            if (!$domain || EmailDomain::fromAddress($account->login) !== $domain->name) {
                throw ValidationException::withMessages(['email_domain_id'=>'Выберите свой домен, соответствующий адресу ящика.']);
            }
        });
    }

    protected function casts(): array
    {
        return ['password' => 'encrypted'];
    }
}
