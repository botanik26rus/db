<?php
namespace App\Models;

use App\Models\Concerns\BelongsToUser;
use Illuminate\Database\Eloquent\{Model, SoftDeletes};
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\ValidationException;

class OkAccount extends Model
{
    use BelongsToUser, SoftDeletes;
    protected $table = 'ok_accounts';
    protected $guarded = ['id','user_id','legacy_id','legacy_is_del','has_phone','has_email','profile_checked_at'];
    protected $hidden = ['pass','code'];
    protected $casts = ['pass'=>'encrypted','code'=>'encrypted','has_phone'=>'boolean','has_email'=>'boolean','profile_checked_at'=>'datetime','followers'=>'integer','eros_rew'=>'integer'];
    protected static function booted(): void
    {
        static::saving(function (self $record) {
            if ($record->exists && $record->isDirty('okid') && $record->tokens()->exists()) {
                throw ValidationException::withMessages(['okid'=>'Сначала удалите связанные токены.']);
            }
        });
    }
    public function tokens(): HasMany { return $this->hasMany(OkAccountToken::class); }
    public function profileUrl(): ?string
    {
        return preg_match('/^[0-9]{1,30}$/D',(string)$this->okid) ? 'https://ok.ru/profile/'.$this->okid : null;
    }
}
