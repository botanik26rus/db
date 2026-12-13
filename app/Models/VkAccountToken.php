<?php
namespace App\Models;

use App\Models\Concerns\BelongsToUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VkAccountToken extends Model
{
    use BelongsToUser;
    protected $guarded = ['id','user_id','vk_account_id','vk_application_id','is_primary','for_friends'];
    public const AUTH_MODES = ['classic'=>'Классический OAuth','vkid'=>'VK ID / PKCE','unknown'=>'Неизвестно'];
    protected $attributes = ['source'=>'oauth'];
    protected $hidden = ['access_token','refresh_token','device_id'];
    protected $casts = ['access_token'=>'encrypted','refresh_token'=>'encrypted','device_id'=>'encrypted','checked_at'=>'datetime','obtained_at'=>'datetime','expires_at'=>'datetime','refresh_attempted_at'=>'datetime','auto_refresh'=>'boolean','is_primary'=>'boolean','for_friends'=>'boolean','permissions_checked_at'=>'datetime','permissions_mask'=>'integer'];
    public const SOURCES = ['oauth'=>'OAuth','legacy'=>'Перенесённый','manual'=>'Вручную'];
    public function account(): BelongsTo { return $this->belongsTo(VkAccount::class,'vk_account_id'); }
    public function application(): BelongsTo { return $this->belongsTo(VkApplication::class,'vk_application_id'); }
}
