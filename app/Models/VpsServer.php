<?php

namespace App\Models;

use App\Models\Concerns\BelongsToUser;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\{BelongsTo, HasMany};
use Illuminate\Validation\ValidationException;

class VpsServer extends Model
{
    use BelongsToUser;

    protected $attributes = ['currency' => 'RUB'];
    protected $fillable = ['vps_hoster_id', 'name', 'country', 'city', 'ip_addresses', 'monthly_cost', 'currency', 'last_paid_on', 'notes'];

    protected function casts(): array { return ['monthly_cost' => 'decimal:2', 'last_paid_on' => 'immutable_date']; }

    public static function normalizeIps(?string $value): ?string
    {
        $ips = [];
        foreach (preg_split('/[\s,;]+/', trim($value ?? ''), -1, PREG_SPLIT_NO_EMPTY) as $ip) {
            if (filter_var($ip, FILTER_VALIDATE_IP) === false) {
                throw ValidationException::withMessages(['ip_addresses' => 'Укажите корректные IPv4 или IPv6, по одному на строку.']);
            }
            $ips[] = inet_ntop(inet_pton($ip));
        }
        return $ips ? implode("\n", array_unique($ips)) : null;
    }

    protected static function booted(): void
    {
        static::saving(function (self $server): void {
            if (($server->exists && $server->isDirty('user_id')) || ! VpsHoster::query()->ownedBy($server->user_id)->whereKey($server->vps_hoster_id)->exists()) {
                throw ValidationException::withMessages(['vps_hoster_id' => 'Выберите собственного хостера.']);
            }
            if ($server->exists && $server->isDirty('vps_hoster_id') && $server->websites()->exists()) throw ValidationException::withMessages(['vps_hoster_id'=>'Сначала отвяжите сайты от сервера.']);
            $server->ip_addresses = self::normalizeIps($server->ip_addresses);
            if (! preg_match('/^[A-Z]{3}$/D', $server->currency ?? 'RUB')) {
                throw ValidationException::withMessages(['currency' => 'Укажите трёхбуквенный код валюты.']);
            }
        });
    }

    public function hoster(): BelongsTo { return $this->belongsTo(VpsHoster::class, 'vps_hoster_id'); }
    public function accounts(): HasMany { return $this->hasMany(VpsServerAccount::class); }
    public function nextPayment(): ?CarbonImmutable { return $this->last_paid_on?->addMonthNoOverflow(); }
    public function daysUntilPayment(): ?int
    {
        $next = $this->nextPayment();
        return $next === null ? null : (int) today(config('app.display_timezone'))->startOfDay()->diffInDays($next->toDateString(), false);
    }
    public function paymentColor(): string
    {
        $days = $this->daysUntilPayment();
        return $days === null || $days > 7 ? 'gray' : ($days <= 3 ? 'danger' : 'warning');
    }
    public function paymentStatus(): string
    {
        $days = $this->daysUntilPayment();
        return match (true) {
            $days === null => 'Нет даты оплаты',
            $days < 0 => 'Просрочено: '.abs($days).' дн.',
            $days === 0 => 'Оплата сегодня',
            default => 'Через '.$days.' дн.',
        };
    }
    public function websites(): \Illuminate\Database\Eloquent\Relations\HasMany { return $this->hasMany(Website::class, 'vps_server_id'); }
}
