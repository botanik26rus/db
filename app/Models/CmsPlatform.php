<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\ValidationException;

class CmsPlatform extends Model
{
    public const CATEGORIES = ['cms'=>'CMS','shop'=>'Интернет-магазины','framework'=>'Фреймворки','forum'=>'Форумы','builder'=>'Конструкторы','other'=>'Прочее'];
    protected $fillable = ['name','category'];
    protected static function booted(): void
    {
        static::saving(function (self $platform): void {
            if (! array_key_exists($platform->category ?? '', self::CATEGORIES)) throw ValidationException::withMessages(['category'=>'Неизвестная категория.']);
        });
    }
    public function websites(): HasMany { return $this->hasMany(Website::class); }
}
