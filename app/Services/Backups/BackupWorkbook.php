<?php

namespace App\Services\Backups;

use RuntimeException;
use ZipArchive;

final class BackupWorkbook
{
    private const NS = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
    private const REL = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
    private const PKG = 'http://schemas.openxmlformats.org/package/2006/relationships';

    public function write(#[\SensitiveParameter] array $data, string $path): void
    {
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) throw new RuntimeException('Cannot create workbook');
        $index = [];
        foreach (BackupSchema::MODULES as $table => [, $title]) {
            foreach ($data['tables'][$table] as $i => $row) $index[$table][$row['id']] = $i + 2;
        }
        $sheets = ['Описание'=>[['Формат', 'Версия', 'Дата экспорта', 'Секреты'], ['personal-data', (string) $data['version'], $data['exported_at'], $data['secrets'] ? 'Да — хранить защищённо' : 'Нет'], ['Владелец', $data['owner']['name'] ?? '', $data['owner']['email'] ?? ''], ['Связи: ID и внутренние гиперссылки. JSON предназначен для восстановления.'], ...array_map(fn ($w) => [$w], $data['warnings'])]];
        $hyperlinks = [];
        $relations = [['Таблица','ID','Поле','Связанная таблица','Связанный ID']];
        $relLinks = [];
        foreach (BackupSchema::MODULES as $table => [, $title, , , $links]) {
            $columns = BackupSchema::columns($table, $data['secrets']);
            $rows = [array_map(fn ($column) => self::label($column), $columns)];
            foreach ($data['tables'][$table] as $i => $row) {
                $rows[] = array_map(fn ($c) => $row[$c], $columns);
                foreach ($links as $field => $target) {
                    if ($row[$field] === null) continue;
                    $targetTitle = BackupSchema::MODULES[$target][1];
                    $location = "'".$targetTitle."'!A".$index[$target][$row[$field]];
                    $hyperlinks[$title][self::column(array_search($field, $columns, true)+1).($i+2)] = $location;
                    $relations[] = [$title,$row['id'],$field,$targetTitle,$row[$field]];
                    $n = count($relations);
                    $relLinks['B'.$n] = "'".$title."'!A".($i+2);
                    $relLinks['E'.$n] = $location;
                }
            }
            $sheets[$title] = $rows;
        }
        $sheets['Связи'] = $relations;
        $hyperlinks['Связи'] = $relLinks;
        $sheets['Файлы'] = [['Таблица','ID','Поле','Файл'], ...array_map(fn ($a) => [$a['table'],$a['id'],$a['field'],$a['name']], $data['attachments'])];
        $types = $workbook = $rels = '';
        $i = 0;
        try {
            foreach ($sheets as $name => $rows) {
                ++$i;
                $this->add($zip, 'xl/worksheets/sheet'.$i.'.xml', $this->sheet($rows, $hyperlinks[$name] ?? []));
                $types .= '<Override PartName="/xl/worksheets/sheet'.$i.'.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
                $workbook .= '<sheet name="'.self::xml($name).'" sheetId="'.$i.'" r:id="rId'.$i.'"/>';
                $rels .= '<Relationship Id="rId'.$i.'" Type="'.self::REL.'/worksheet" Target="worksheets/sheet'.$i.'.xml"/>';
            }
            $this->add($zip, '[Content_Types].xml', '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'.$types.'</Types>');
            $this->add($zip, '_rels/.rels', '<Relationships xmlns="'.self::PKG.'"><Relationship Id="rId1" Type="'.self::REL.'/officeDocument" Target="xl/workbook.xml"/></Relationships>');
            $this->add($zip, 'xl/workbook.xml', '<workbook xmlns="'.self::NS.'" xmlns:r="'.self::REL.'"><bookViews><workbookView/></bookViews><sheets>'.$workbook.'</sheets></workbook>');
            $this->add($zip, 'xl/_rels/workbook.xml.rels', '<Relationships xmlns="'.self::PKG.'">'.$rels.'<Relationship Id="rIdStyles" Type="'.self::REL.'/styles" Target="styles.xml"/></Relationships>');
            $this->add($zip, 'xl/styles.xml', '<styleSheet xmlns="'.self::NS.'"><fonts count="3"><font><sz val="11"/><name val="Calibri"/></font><font><b/><color rgb="FFFFFFFF"/><sz val="11"/><name val="Calibri"/></font><font><u/><color rgb="FF0563C1"/><sz val="11"/><name val="Calibri"/></font></fonts><fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FF264653"/><bgColor indexed="64"/></patternFill></fill></fills><borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs><cellXfs count="3"><xf numFmtId="49" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/><xf numFmtId="49" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/><xf numFmtId="49" fontId="2" fillId="0" borderId="0" xfId="0" applyFont="1"/></cellXfs><cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>');
        } finally {
            if (! $zip->close()) throw new RuntimeException('Cannot finalize workbook');
        }
    }

    private function sheet(#[\SensitiveParameter] array $rows, array $links): string
    {
        $max = max(array_map('count', $rows));
        if (count($rows) > 1048576 || $max > 16384) throw new RuntimeException('Excel capacity exceeded');
        $xml = '<worksheet xmlns="'.self::NS.'"><sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews><cols>';
        for ($c=1; $c<=$max; $c++) $xml .= '<col min="'.$c.'" max="'.$c.'" width="'.($c===1 ? 18 : 28).'" customWidth="1"/>';
        $xml .= '</cols><sheetData>';
        foreach ($rows as $i => $row) {
            $n = $i+1;
            $xml .= '<row r="'.$n.'">';
            foreach ($row as $j => $value) {
                $ref = self::column($j+1).$n;
                $value = is_array($value) ? json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE) : (is_bool($value) ? ($value?'1':'0') : (string) $value);
                if (mb_strlen($value) > 32767) $value = mb_substr($value, 0, 32740).'… (полностью в JSON)';
                $style = $n===1 ? 1 : (isset($links[$ref]) ? 2 : 0);
                $xml .= '<c r="'.$ref.'" s="'.$style.'" t="inlineStr"><is><t xml:space="preserve">'.self::xml($value).'</t></is></c>';
            }
            $xml .= '</row>';
        }
        $xml .= '</sheetData><autoFilter ref="A1:'.self::column($max).count($rows).'"/>';
        if ($links) {
            $xml .= '<hyperlinks>';
            foreach ($links as $ref => $location) $xml .= '<hyperlink ref="'.$ref.'" location="'.self::xml($location).'"/>';
            $xml .= '</hyperlinks>';
        }
        return $xml.'</worksheet>';
    }
    private static function label(string $field): string
    {
        $labels = ['api_id'=>'API ID Telegram','api_hash'=>'API Hash Telegram','peer_kind'=>'Тип идентификатора','peer_id'=>'ID сообщества','kind'=>'Тип сообщества','title'=>'Название','synced_at'=>'Синхронизация','telegram_account_id'=>'Telegram-аккаунт (ID)','telegram_id'=>'Telegram ID','profile_name'=>'Имя профиля Telegram','is_premium'=>'Telegram Premium','bot_id'=>'Bot ID','bot_token'=>'Токен BotFather','cloud_password'=>'Облачный пароль','local_passcode'=>'Локальный PIN / код-пароль','short_description'=>'Краткое описание','api_status'=>'Статус API','okid'=>'OK ID','ok_account_id'=>'Аккаунт ОК (ID)','ok_application_id'=>'Приложение ОК (ID)','legacy_id'=>'ID в ok_acc','legacy_is_del'=>'Исходный is_del','session_secret_key'=>'Секрет сессии','application_key'=>'Публичный ключ','has_phone'=>'Телефон в ОК','has_email'=>'Почта в ОК','profile_checked_at'=>'Профиль обновлён','code'=>'Исходный код','phone_number_id'=>'Связанный номер телефона (ID)','groups_synced_at'=>'Группы обновлены','vk_group_id'=>'ID сообщества ВК','screen_name'=>'Короткий адрес','group_type'=>'Тип сообщества','visibility'=>'Доступ','members_count'=>'Число участников','group_role'=>'Роль в сообществе','activity'=>'Тематика / статус','verified'=>'Верификация','email_domain_id'=>'Почтовый домен (ID)','webmail_host'=>'Хост веб-почты','browser_enabled'=>'Автозаполнение Chrome','browser_url'=>'Адрес веб-входа','browser_login'=>'Логин веб-входа','browser_password'=>'Пароль веб-входа','source'=>'Источник токена','for_friends'=>'Токен для автоприёма','friend_token_policy'=>'Выбор токена для автоприёма','stats_auto_enabled'=>'Автообновление статистики','permissions_mask'=>'Маска проверенных прав','permissions_checked_at'=>'Дата проверки прав','permissions_error'=>'Ошибка проверки прав','vk_application_id'=>'Приложение ВК (ID)','vk_account_id'=>'Аккаунт ВК (ID)','client_id'=>'ID приложения','client_secret'=>'Защищённый ключ','service_token'=>'Сервисный ключ','mode'=>'Авторизация','auth_mode'=>'Способ получения токена','requested_scope'=>'Запрошенные при получении права','scope'=>'Запрашиваемые права','granted_scope'=>'Выданные права','api_version'=>'Версия API','access_token'=>'Access Token','refresh_token'=>'Refresh Token','device_id'=>'Device ID','obtained_at'=>'Получен','expires_at'=>'Истекает','auto_refresh'=>'Автообновление','is_primary'=>'Основной токен','checked_at'=>'Проверен','check_error'=>'Ошибка проверки','refresh_attempted_at'=>'Попытка обновления','refresh_error'=>'Ошибка обновления','token_status'=>'Состояние токена','token_checked_at'=>'Проверен токен','token_error'=>'Ошибка токена','stats_checked_at'=>'Обновлён профиль','stats_attempted_at'=>'Попытка обновления','stats_error'=>'Ошибка статистики','vk_last_seen_at'=>'Последний онлайн','vk_online'=>'Онлайн при проверке','vk_screen_name'=>'Короткий адрес ВК','vk_profile_status'=>'Состояние профиля','vk_photo_url'=>'Фото ВК (URL)','dns_nameservers'=>'DNS-серверы','dns_public_ips'=>'Публичные IP','dns_records'=>'DNS-записи (JSON)','dns_zone_status'=>'Состояние зоны','dns_checked_at'=>'DNS проверено','category'=>'Категория','domain_id'=>'Домен (ID)','cms_platform_id'=>'CMS (ID)','website_id'=>'Сайт (ID)','url'=>'Адрес сайта','admin_url'=>'Панель управления','platform_version'=>'Версия CMS / платформы','hosting_type'=>'Тип размещения','status'=>'Статус','file_path'=>'Путь к файлам','repository_url'=>'Репозиторий','started_on'=>'Дата создания сайта','role'=>'Роль','login_url'=>'Адрес входа','engine'=>'СУБД','host'=>'Хост','port'=>'Порт','type'=>'Тип SIM','description'=>'Описание','mobile_device_id'=>'Телефон (ID)','slot_number'=>'Слот','imei'=>'IMEI','mobile_device_slot_id'=>'Слот (ID)','adapter_id'=>'Адаптер (ID)','person_id'=>'Персона (ID)','contract_number'=>'Номер договора','contract_signed_on'=>'Дата договора','cabinet_url'=>'URL личного кабинета','email_account_id'=>'Почта (ID)','vps_hoster_id'=>'Хостер (ID)','vps_server_id'=>'VPS (ID)','country'=>'Страна','city'=>'Город','ip_addresses'=>'IP-адреса','monthly_cost'=>'Стоимость за месяц','currency'=>'Валюта','last_paid_on'=>'Последняя оплата','notes'=>'Примечание','id'=>'ID','name'=>'Название / домен','website'=>'Сайт','api_driver'=>'Драйвер API','label'=>'Подключение','domain_registrar_id'=>'Регистратор (ID)','registrar_account_id'=>'Подключение (ID)','credentials'=>'Доступ API (JSON)','login'=>'Логин','password'=>'Пароль','number'=>'Телефон','operator'=>'Оператор','vkid'=>'VK ID','username'=>'Имя','email'=>'Почта','pass'=>'Пароль','token'=>'Токен','desc'=>'Описание','time'=>'Время','friends'=>'Друзья','friendsget'=>'Друзья (число)','followers'=>'Подписчики','price'=>'Цена','mess'=>'Сообщения','check_token'=>'Токен валиден','mobile'=>'Телефон подтверждён','eros_rew'=>'Eros Reward','image'=>'Старый аватар','private_image'=>'Приватный аватар','deleted_at'=>'Удалён','external_service_id'=>'ID услуги','external_state'=>'Состояние API','external_service_type'=>'Тип услуги','external_subtype'=>'Подтип','external_uplink_id'=>'Родительская услуга','registered_on'=>'Дата регистрации','expires_on'=>'Дата окончания','api_synced_at'=>'Синхронизация','created_at'=>'Создан','updated_at'=>'Изменён'];
        return $labels[$field] ?? $field;
    }
    private static function column(int $i): string { $s=''; while ($i>0) { $i--; $s=chr(65+$i%26).$s; $i=intdiv($i,26); } return $s; }
    private static function xml(string $s): string {
        // Escape Excel's own _xNNNN_ markers so credentials are displayed literally.
        $s = preg_replace('/_(?=x[0-9a-fA-F]{4}_)/', '_x005F_', $s) ?? $s;
        return htmlspecialchars(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u', '', $s) ?? '', ENT_QUOTES | ENT_XML1 | ENT_SUBSTITUTE, 'UTF-8');
    }
    private function add(ZipArchive $zip, string $name, string $xml): void { if (! $zip->addFromString($name, '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'.$xml)) throw new RuntimeException('Cannot write workbook'); }
}
