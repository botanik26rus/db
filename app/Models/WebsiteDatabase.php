<?php

namespace App\Models;

use App\Models\Concerns\BelongsToUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\ValidationException;

class WebsiteDatabase extends Model
{
    use BelongsToUser;
    protected $fillable = ['name','engine','host','port','login','password','admin_url','notes'];
    protected $hidden = ['password'];
    public const ENGINES = ['mysql'=>'MySQL','mariadb'=>'MariaDB','pgsql'=>'PostgreSQL','sqlite'=>'SQLite','mongodb'=>'MongoDB','sqlserver'=>'Microsoft SQL Server','redis'=>'Redis','oracle'=>'Oracle','other'=>'Другая'];
    public const PORTS = ['mysql'=>3306,'mariadb'=>3306,'pgsql'=>5432,'mongodb'=>27017,'sqlserver'=>1433,'redis'=>6379,'oracle'=>1521];
    protected $attributes = ['engine'=>'mysql'];
    public static function defaultHost(string $engine): ?string { return isset(self::PORTS[$engine]) ? 'localhost' : null; }
    protected function casts(): array { return ['password'=>'encrypted','port'=>'integer']; }

    protected static function booted(): void
    {
        static::saving(function (self $record): void {
            if (($record->exists && $record->isDirty(['user_id','website_id'])) || ! Website::query()->ownedBy($record->user_id)->whereKey($record->website_id)->exists()) throw ValidationException::withMessages(['website_id'=>'Выберите собственный сайт.']);
            if (! array_key_exists($record->engine ?? '', self::ENGINES)) throw ValidationException::withMessages(['engine'=>'Неизвестная СУБД.']);
            if (! $record->exists) {
                if (! array_key_exists('host', $record->getAttributes())) $record->host = self::defaultHost($record->engine);
                if (! array_key_exists('port', $record->getAttributes())) $record->port = self::PORTS[$record->engine] ?? null;
            }
            if ($record->engine === 'sqlite') { $record->host = null; $record->port = null; }
            if ($record->port !== null && (! filter_var($record->getAttributes()['port'], FILTER_VALIDATE_INT, ['options'=>['min_range'=>1,'max_range'=>65535]]))) throw ValidationException::withMessages(['port'=>'Порт от 1 до 65535.']);
        });
    }
    public function website(): BelongsTo { return $this->belongsTo(Website::class); }
}
