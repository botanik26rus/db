<?php

namespace App\Models;

use App\Models\Concerns\BelongsToUser;
use App\Support\DomainName;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use InvalidArgumentException;

class Domain extends Model
{
    use BelongsToUser;

    public const DNS_FIELDS = ['dns_nameservers','dns_public_ips','dns_records','dns_zone_status','dns_checked_at'];

    public const API_FIELDS = ['external_service_id', 'external_state', 'external_service_type', 'external_subtype', 'external_uplink_id', 'registered_on', 'expires_on'];

    protected function casts(): array
    {
        return ['registered_on' => 'date', 'expires_on' => 'date', 'api_synced_at' => 'datetime', 'dns_checked_at'=>'datetime'];
    }

    protected static function booted(): void
    {
        static::saving(function (self $domain): void {
            if ($domain->exists && $domain->isDirty(['name', 'domain_registrar_id'])) {
                $domain->clearApiData();
            }
            if ($domain->registrar_account_id !== null && (! $domain->exists || $domain->isDirty(['registrar_account_id', 'user_id', 'domain_registrar_id']))) {
                $valid = RegistrarAccount::query()->ownedBy($domain->user_id)
                    ->whereKey($domain->registrar_account_id)->where('domain_registrar_id', $domain->domain_registrar_id)->exists();
                if (! $valid) {
                    throw \Illuminate\Validation\ValidationException::withMessages(['registrar_account_id' => 'Подключение должно принадлежать владельцу домена и его регистратору.']);
                }
            }
        });
    }

    public function clearApiData(): void
    {
        $this->forceFill(array_fill_keys([...self::API_FIELDS, ...self::DNS_FIELDS, 'registrar_account_id', 'api_synced_at'], null));
    }

    public function registrarAccount(): BelongsTo
    {
        return $this->belongsTo(RegistrarAccount::class);
    }

    protected $fillable = ['name', 'domain_registrar_id'];

    protected function name(): Attribute
    {
        return Attribute::make(
            set: fn (string $value): string => DomainName::normalize($value)
                ?? throw new InvalidArgumentException('Invalid domain name.'),
        );
    }

    public function registrar(): BelongsTo
    {
        return $this->belongsTo(DomainRegistrar::class, 'domain_registrar_id');
    }
    public function websites(): \Illuminate\Database\Eloquent\Relations\HasMany { return $this->hasMany(Website::class, 'domain_id'); }
}
