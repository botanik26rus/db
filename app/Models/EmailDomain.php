<?php

namespace App\Models;

use App\Models\Concerns\BelongsToUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\ValidationException;

class EmailDomain extends Model
{
    use BelongsToUser;
    protected $fillable = ['name', 'webmail_host'];

    public static function normalizeHost(?string $value, bool $allowPort = false): ?string
    {
        $value = strtolower(trim($value ?? ''));
        if ($value === '') return null;
        $host = $value;
        $port = null;
        if ($allowPort && preg_match('/^([^:]+):([1-9][0-9]{0,4})$/D', $value, $m)) {
            $host = $m[1]; $port = (int) $m[2];
            if ($port > 65535) return null;
        }
        if (strlen($host) > 253 || !preg_match('/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)*[a-z](?:[a-z0-9-]{0,61}[a-z0-9])?$/D', $host)) return null;
        return $host.($port === null ? '' : ':'.$port);
    }

    public static function fromAddress(string $address): ?string
    {
        $at = strrpos($address, '@');
        return $at === false || $at === 0 ? null : self::normalizeHost(substr($address, $at + 1));
    }

    protected static function booted(): void
    {
        static::saving(function (self $domain): void {
            if ($domain->hestia_connection_id !== null && !HestiaConnection::query()->ownedBy($domain->user_id)->whereKey($domain->hestia_connection_id)->exists()) throw ValidationException::withMessages(['hestia_connection_id'=>'Выберите собственное подключение.']);
            $name = self::normalizeHost($domain->name);
            $host = self::normalizeHost($domain->webmail_host, true);
            if ($name === null) throw ValidationException::withMessages(['name'=>'Укажите почтовый домен без протокола.']);
            if (filled($domain->webmail_host) && $host === null) throw ValidationException::withMessages(['webmail_host'=>'Укажите имя хоста без HTTP/HTTPS, при необходимости с портом.']);
            $domain->name = $name; $domain->webmail_host = $host;
            if ($domain->exists && ($domain->isDirty('user_id') || ($domain->isDirty('name') && $domain->accounts()->exists()))) {
                throw ValidationException::withMessages(['name'=>'Нельзя изменить владельца или домен, к которому привязаны ящики.']);
            }
        });
    }

    public function hestiaConnection(): \Illuminate\Database\Eloquent\Relations\BelongsTo { return $this->belongsTo(HestiaConnection::class); }
    public function accounts(): HasMany { return $this->hasMany(EmailAccount::class); }
}
