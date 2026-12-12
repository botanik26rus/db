<?php

namespace App\Models;

use App\Models\Concerns\BelongsToUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\ValidationException;

class WebsiteAccount extends Model
{
    use BelongsToUser;
    protected $fillable = ['login','password','email_account_id','role','login_url','notes'];
    protected $hidden = ['password'];
    protected function casts(): array { return ['password'=>'encrypted']; }

    protected static function booted(): void
    {
        static::saving(function (self $record): void {
            if (($record->exists && $record->isDirty(['user_id','website_id'])) || ! Website::query()->ownedBy($record->user_id)->whereKey($record->website_id)->exists()) throw ValidationException::withMessages(['website_id'=>'Выберите собственный сайт.']);
            if ($record->email_account_id !== null && ! EmailAccount::query()->ownedBy($record->user_id)->whereKey($record->email_account_id)->exists()) throw ValidationException::withMessages(['email_account_id'=>'Выберите собственную почту.']);
        });
    }
    public function website(): BelongsTo { return $this->belongsTo(Website::class); }
    public function emailAccount(): BelongsTo { return $this->belongsTo(EmailAccount::class); }
}
