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
            // Imported rows are independent inventory entries, even if OK ID was blank or repeated.
            if (!$record->exists && $record->legacy_id !== null) return;
            if ($record->exists && !$record->isDirty('okid')) return;
            if ($record->exists && trim((string)$record->getOriginal('okid')) !== '' && $record->tokens()->exists()) {
                throw ValidationException::withMessages(['okid'=>'Сначала отвяжите связанные токены.']);
            }
            if (trim((string)$record->okid) === '') throw ValidationException::withMessages(['okid'=>'Укажите OK ID.']);
            $same = self::withTrashed()->ownedBy($record->user_id)->where('okid',$record->okid);
            if ($record->exists) $same->where('id','!=',$record->id);
            if ($same->exists()) throw ValidationException::withMessages(['okid'=>'Аккаунт с таким OK ID уже есть.']);
        });
        static::updated(function (self $record) {
            if ($record->wasChanged('okid')) {
                $record->tokens()->ownedBy($record->user_id)->update([
                    'status'=>null,'checked_at'=>null,'check_error'=>null,'is_primary'=>null,
                ]);
            }
        });
    }
    public function tokens(): HasMany { return $this->hasMany(OkAccountToken::class); }
    public function profileUrl(): ?string
    {
        return preg_match('/^[0-9]{1,30}$/D',(string)$this->okid) ? 'https://ok.ru/profile/'.$this->okid : null;
    }
}
