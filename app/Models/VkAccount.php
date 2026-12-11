<?php

namespace App\Models;

use App\Models\Concerns\BelongsToUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;

class VkAccount extends Model
{
    use HasFactory, SoftDeletes, BelongsToUser;

    // Владелец назначается сервером через отношение, не через данные формы.
    protected $guarded = ['id', 'user_id'];

    protected $hidden = ['pass', 'token'];

    // Указываем Laravel, какие поля нужно автоматически превращать в типы PHP
    protected $casts = [
        'check_token' => 'boolean',
        'mobile' => 'boolean',
        'eros_rew' => 'boolean',
        'friendsget' => 'integer',
        'followers' => 'integer',
        'mess' => 'integer',
    ];
}
