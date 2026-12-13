<?php
namespace App\Services\Vk;

use App\Models\{VkAccount, VkAccountToken, VkApplication};
use Illuminate\Support\Facades\DB;

final class VkTokenPermissions
{
    public const BITS = [1=>'notify',2=>'friends',4=>'photos',8=>'audio',16=>'video',64=>'stories',128=>'pages',256=>'menu',512=>'wallmenu',1024=>'status',2048=>'notes',4096=>'messages',8192=>'wall',32768=>'ads',65536=>'offline',131072=>'docs',262144=>'groups',524288=>'notifications',1048576=>'stats',4194304=>'email',8388608=>'adsweb',16777216=>'leads',33554432=>'group_messages',67108864=>'exchange',134217728=>'market',268435456=>'phone'];
    public const LABELS = ['notify'=>'Уведомления приложения','friends'=>'Друзья','photos'=>'Фотографии','audio'=>'Аудио','video'=>'Видео','stories'=>'Истории','pages'=>'Страницы','menu'=>'Меню','wallmenu'=>'Меню стены','status'=>'Статус','notes'=>'Заметки','messages'=>'Сообщения','wall'=>'Стена','ads'=>'Реклама','offline'=>'Офлайн-доступ','docs'=>'Документы','groups'=>'Сообщества','notifications'=>'Уведомления','stats'=>'Статистика','email'=>'Электронная почта','adsweb'=>'Веб-реклама','leads'=>'Лиды','group_messages'=>'Сообщения сообществ','exchange'=>'Обмен','market'=>'Товары','phone'=>'Телефон'];
    public function __construct(private VkApi $api) {}
    public static function names(int $mask): array
    {
        return array_values(array_filter(self::BITS,fn($name,$bit)=>($mask & $bit)===$bit,ARRAY_FILTER_USE_BOTH));
    }
    public function check(VkAccountToken $entry): void
    {
        $account=VkAccount::query()->ownedBy($entry->user_id)->find($entry->vk_account_id);
        $app=VkApplication::query()->ownedBy($entry->user_id)->find($entry->vk_application_id);
        if (!$account || !$app || !$entry->access_token) return;
        $mask=null; $error=null;
        try {
            $profile=$this->api->profile($entry->access_token,false,$app->api_version);
            if (!$this->api->matches($account->vkid,$profile)) throw new VkApiException('account_mismatch');
            $mask=$this->api->permissions($entry->access_token,$app->api_version);
        } catch (VkApiException $e) { $error=$e->reason; }
        DB::transaction(function() use ($entry,$account,$app,$mask,$error) {
            $current=VkAccount::query()->ownedBy($entry->user_id)->lockForUpdate()->find($account->id);
            $fresh=VkAccountToken::query()->ownedBy($entry->user_id)->where('vk_account_id',$account->id)->lockForUpdate()->find($entry->id);
            if (!$current || !$fresh || $current->vkid!==$account->vkid || $fresh->vk_application_id!==$app->id || $fresh->getRawOriginal('access_token')!==$entry->getRawOriginal('access_token')) return;
            $fresh->forceFill(['permissions_mask'=>$mask,'permissions_checked_at'=>now(),'permissions_error'=>$error])->save();
        },3);
    }
}
