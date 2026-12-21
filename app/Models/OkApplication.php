<?php
namespace App\Models;

use App\Models\Concerns\BelongsToUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\ValidationException;

class OkApplication extends Model
{
    use BelongsToUser;
    protected $table = 'ok_applications';
    protected $guarded = ['id','user_id'];
    protected $hidden = ['client_secret'];
    protected $casts = ['client_secret'=>'encrypted'];
    public const PERMISSIONS = ['VALUABLE_ACCESS','LONG_ACCESS_TOKEN','PHOTO_CONTENT','GROUP_CONTENT','VIDEO_CONTENT','APP_INVITE','GET_EMAIL'];
    protected static function booted(): void
    {
        static::saving(function (self $record) {
            if ($record->exists && $record->isDirty('client_id') && $record->tokens()->exists()) throw ValidationException::withMessages(['client_id'=>'ID приложения со связанными токенами изменить нельзя.']);
        });
        static::updated(function (self $record) {
            if ($record->wasChanged(['application_key','client_secret'])) $record->tokens()->ownedBy($record->user_id)->update(['status'=>null,'checked_at'=>null,'check_error'=>null]);
        });
    }
    public function tokens(): HasMany { return $this->hasMany(OkAccountToken::class); }
}
