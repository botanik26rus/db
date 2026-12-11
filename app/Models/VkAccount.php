<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;

class VkAccount extends Model
{
    use HasFactory, SoftDeletes;

    // Разрешаем массовое заполнение для всех полей, кроме id
    protected $guarded = ['id'];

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
