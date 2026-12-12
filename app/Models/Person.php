<?php

namespace App\Models;

use App\Models\Concerns\BelongsToUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\ValidationException;

class Person extends Model
{
    use BelongsToUser;

    // The schema deliberately uses persons, not Eloquent's default people.
    protected $table = 'persons';

    protected $fillable = ['name', 'notes'];

    protected static function booted(): void
    {
        static::saving(function (self $record): void {
            if ($record->exists && $record->isDirty('user_id')) {
                throw ValidationException::withMessages(['user_id' => 'Владелец записи не изменяется.']);
            }
        });
    }

    public function simCards(): HasMany { return $this->hasMany(PhoneNumber::class); }
}
