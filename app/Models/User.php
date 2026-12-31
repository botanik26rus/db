<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements FilamentUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_super_admin' => 'boolean',
        ];
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return $panel->getId() === 'admin';
    }

    public function isSuperAdmin(): bool
    {
        return $this->is_super_admin === true;
    }

    public function registrarAccounts(): HasMany
    {
        return $this->hasMany(RegistrarAccount::class);
    }

    public function emailAccounts(): HasMany
    {
        return $this->hasMany(EmailAccount::class);
    }

    public function phoneNumbers(): HasMany
    {
        return $this->hasMany(PhoneNumber::class);
    }

    public function vpsHosters(): HasMany
    {
        return $this->hasMany(VpsHoster::class);
    }

    public function vpsServers(): HasMany
    {
        return $this->hasMany(VpsServer::class);
    }

    public function vpsServerAccounts(): HasMany
    {
        return $this->hasMany(VpsServerAccount::class);
    }

    public function persons(): HasMany { return $this->hasMany(Person::class); }
    public function mobileDevices(): HasMany { return $this->hasMany(MobileDevice::class); }
    public function mobileDeviceSlots(): HasMany { return $this->hasMany(MobileDeviceSlot::class); }

    public function domains(): HasMany
    {
        return $this->hasMany(Domain::class);
    }

    public function telegramAccounts(): HasMany { return $this->hasMany(TelegramAccount::class); }
    public function telegramBots(): HasMany { return $this->hasMany(TelegramBot::class); }

    public function okAccounts(): HasMany { return $this->hasMany(OkAccount::class); }
    public function okApplications(): HasMany { return $this->hasMany(OkApplication::class); }
    public function okAccountTokens(): HasMany { return $this->hasMany(OkAccountToken::class); }

    public function vkApplications(): HasMany { return $this->hasMany(VkApplication::class); }
    public function vkAccountTokens(): HasMany { return $this->hasMany(VkAccountToken::class); }

    public function vkAccounts(): HasMany
    {
        return $this->hasMany(VkAccount::class);
    }
    public function websites(): \Illuminate\Database\Eloquent\Relations\HasMany { return $this->hasMany(Website::class, 'user_id'); }
}
