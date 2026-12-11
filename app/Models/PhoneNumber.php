<?php

namespace App\Models;

use App\Models\Concerns\BelongsToUser;
use App\Support\PhoneNumber as Number;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class PhoneNumber extends Model
{
    use BelongsToUser;

    protected $fillable = ['number', 'operator'];

    protected function number(): Attribute
    {
        return Attribute::make(set: function (string $value): string {
            return Number::normalize($value) ?? throw ValidationException::withMessages([
                'number' => 'Введите номер в международном формате, например +79001234567.',
            ]);
        });
    }
}
