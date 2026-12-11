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
}
