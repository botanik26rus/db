<?php

namespace App\Models;

use App\Models\Concerns\BelongsToUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\ValidationException;

class VkAccountGroup extends Model
{
    use BelongsToUser;

    protected $guarded = ['id', 'user_id', 'vk_account_id'];
    protected $casts = ['vk_group_id'=>'integer', 'members_count'=>'integer', 'verified'=>'boolean'];

    public const TYPES = ['group'=>'Группа', 'page'=>'Публичная страница', 'event'=>'Мероприятие'];
    public const VISIBILITIES = ['open'=>'Открытая', 'closed'=>'Закрытая', 'private'=>'Частная'];
    public const ROLES = ['member'=>'Участник / подписчик', 'moderator'=>'Модератор', 'editor'=>'Редактор', 'administrator'=>'Администратор', 'manager'=>'Руководитель (роль не уточнена)', 'advertiser'=>'Рекламодатель'];

    protected static function booted(): void
    {
        static::saving(function (self $group): void {
            if (($group->exists && $group->isDirty(['user_id','vk_account_id'])) || !VkAccount::withTrashed()->ownedBy($group->user_id)->whereKey($group->vk_account_id)->exists()) {
                throw ValidationException::withMessages(['vk_account_id'=>'Группа должна принадлежать собственному аккаунту ВКонтакте.']);
            }
        });
    }

    public function account(): BelongsTo { return $this->belongsTo(VkAccount::class, 'vk_account_id'); }

    public function groupUrl(): string
    {
        // Use the canonical numeric community URL, never arbitrary URLs from API/backup.
        $prefix = match ($this->group_type) { 'page'=>'public', 'event'=>'event', default=>'club' };
        return 'https://vk.com/'.$prefix.$this->vk_group_id;
    }
}
