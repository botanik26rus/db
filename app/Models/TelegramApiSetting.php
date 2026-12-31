<?php

namespace App\Models;

use App\Models\Concerns\BelongsToUser;
use Illuminate\Database\Eloquent\Model;

class TelegramApiSetting extends Model
{
    use BelongsToUser;
    protected $fillable = ['api_id','api_hash'];
    protected $hidden = ['api_id','api_hash'];
    protected $casts = ['api_id'=>'encrypted','api_hash'=>'encrypted'];

    public static function validId(#[\SensitiveParameter] mixed $id): bool
    {
        return is_string($id) && preg_match('/^[1-9][0-9]{0,9}$/D', $id) === 1 && (int)$id <= 2147483647;
    }

    public static function validHash(#[\SensitiveParameter] mixed $hash): bool
    {
        return is_string($hash) && preg_match('/^[a-fA-F0-9]{32}$/D', $hash) === 1;
    }
}
