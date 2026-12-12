<?php

namespace App\Models;

use App\Models\Concerns\BelongsToUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\{BelongsTo, HasMany};
use Illuminate\Validation\ValidationException;

class Website extends Model
{
    use BelongsToUser;
    public const TYPES = ['shared'=>'Виртуальный хостинг','vps'=>'VPS','dedicated'=>'Выделенный сервер','cloud'=>'Облако','local'=>'Локальный сервер','other'=>'Другое'];
    public const STATUSES = ['active'=>'Работает','development'=>'В разработке','disabled'=>'Отключён','archived'=>'Архивный'];
    protected $attributes = ['status'=>'development'];
    protected $fillable = ['name','url','domain_id','cms_platform_id','vps_hoster_id','vps_server_id','admin_url','platform_version','hosting_type','status','file_path','repository_url','started_on','notes'];
    protected function casts(): array { return ['started_on'=>'date']; }

    protected static function booted(): void
    {
        static::saving(function (self $site): void {
            if ($site->exists && $site->isDirty('user_id')) throw ValidationException::withMessages(['user_id'=>'Владелец не изменяется.']);
            foreach (['domain_id'=>Domain::class,'vps_hoster_id'=>VpsHoster::class,'vps_server_id'=>VpsServer::class] as $field=>$model) {
                if ($site->$field !== null && ! $model::query()->ownedBy($site->user_id)->whereKey($site->$field)->exists()) throw ValidationException::withMessages([$field=>'Выберите собственную запись.']);
            }
            if ($site->vps_server_id !== null) {
                $server = VpsServer::query()->ownedBy($site->user_id)->findOrFail($site->vps_server_id);
                if (! VpsHoster::query()->ownedBy($site->user_id)->whereKey($server->vps_hoster_id)->exists()) throw ValidationException::withMessages(['vps_server_id'=>'Некорректный хостер сервера.']);
                $site->vps_hoster_id = $server->vps_hoster_id;
                $site->hosting_type = 'vps';
            }
            if (! array_key_exists($site->status ?? '', self::STATUSES) || ($site->hosting_type !== null && ! array_key_exists($site->hosting_type, self::TYPES))) throw ValidationException::withMessages(['status'=>'Некорректный статус или тип размещения.']);
        });
    }
    public function domain(): BelongsTo { return $this->belongsTo(Domain::class); }
    public function platform(): BelongsTo { return $this->belongsTo(CmsPlatform::class, 'cms_platform_id'); }
    public function hoster(): BelongsTo { return $this->belongsTo(VpsHoster::class, 'vps_hoster_id'); }
    public function server(): BelongsTo { return $this->belongsTo(VpsServer::class, 'vps_server_id'); }
    public function accounts(): HasMany { return $this->hasMany(WebsiteAccount::class); }
    public function databases(): HasMany { return $this->hasMany(WebsiteDatabase::class); }
}
