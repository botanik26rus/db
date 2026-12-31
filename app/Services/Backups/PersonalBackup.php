<?php

namespace App\Services\Backups;

use App\Models\{DomainRegistrar, User, VkAccount};
use Illuminate\Support\Facades\{DB, Storage};
use RuntimeException;

final class PersonalBackup
{
    public const MAX_BYTES = 32 * 1024 * 1024;
    public const MAX_IMAGE = 5 * 1024 * 1024;

    public function snapshot(User $user, bool $secrets): array
    {
        BackupSchema::assertCoverage();
        return DB::transaction(function () use ($user, $secrets) {
            $data = ['format'=>'personal-data', 'version'=>BackupSchema::VERSION, 'exported_at'=>now()->toIso8601String(), 'secrets'=>$secrets, 'owner'=>['name'=>$user->name,'email'=>$user->email], 'tables'=>[], 'attachments'=>[], 'warnings'=>[]];
            $total = 0;
            foreach (BackupSchema::MODULES as $table => [$model]) {
                $query = $model::query();
                if (! in_array($table, BackupSchema::SHARED_TABLES, true)) {
                    $query->ownedBy($user);
                }
                if (in_array($table,['vk_accounts','ok_accounts'],true)) {
                    $query->withTrashed();
                }
                $data['tables'][$table] = [];
                foreach ($query->orderBy('id')->cursor() as $record) {
                    $row = [];
                    foreach (BackupSchema::columns($table, $secrets) as $column) {
                        // Read raw values for dates, booleans and IDs; only explicitly listed
                        // encrypted fields are decrypted for the protected backup.
                        $row[$column] = $secrets && (in_array($column, ['credentials','password','browser_password','client_secret','service_token','access_token','refresh_token','device_id','session_secret_key','cloud_password','local_passcode','bot_token','api_id','api_hash'], true) || ($table==='ok_accounts' && in_array($column,['pass','code'],true)))
                            ? $record->getAttribute($column) : $record->getRawOriginal($column);
                    }
                    if ($table === 'telegram_accounts') $row['is_premium'] = $record->is_premium;
                    if ($table === 'vk_accounts') {
                        $this->avatar($record, $user, $data, $total);
                    }
                    $data['tables'][$table][] = $row;
                }
            }
            $data['tables']['phone_numbers'] = self::adaptersFirst($data['tables']['phone_numbers']);
            $this->checkLinks($data);
            return $data;
        });
    }

    public static function adaptersFirst(array $rows): array
    {
        // Adapters may be added after a profile; their original IDs are not necessarily lower.
        usort($rows, static fn (array $a, array $b): int => (int) ($b['type'] === 'adapter') <=> (int) ($a['type'] === 'adapter'));
        return $rows;
    }

    public function checkLinks(#[\SensitiveParameter] array $data): void
    {
        $ids = [];
        foreach (BackupSchema::MODULES as $table => [, , , , $links]) {
            $ids[$table] = [];
            foreach ($data['tables'][$table] as $row) {
                $id = $row['id'];
                if (isset($ids[$table][$id])) {
                    throw new RuntimeException('Duplicate backup ID');
                }
                foreach ($links as $field => $target) {
                    $ref = $row[$field];
                    if ($ref === null && BackupSchema::nullableLink($table, $field)) {
                        continue;
                    }
                    if (! isset($ids[$target][$ref])) {
                        throw new RuntimeException('Invalid backup relation');
                    }
                    if (in_array($table,['vk_accounts','telegram_accounts'],true) && $field === 'phone_number_id' && ($ids[$target][$ref]['type'] === 'adapter' || empty($ids[$target][$ref]['number']))) {
                        throw new RuntimeException('Invalid account phone relation');
                    }
                    if ($table === 'email_accounts' && $field === 'email_domain_id' && \App\Models\EmailDomain::fromAddress($row['login']) !== $ids[$target][$ref]['name']) throw new RuntimeException('Invalid mail domain relation');
                    if ($table === 'phone_numbers' && $field === 'adapter_id' && ($row['type'] !== 'esim' || $ids[$target][$ref]['type'] !== 'adapter' || $row['mobile_device_slot_id'] !== null)) {
                        throw new RuntimeException('Invalid backup relation');
                    }
                    if ($table === 'websites' && $field === 'vps_server_id' && ((string) $ids[$target][$ref]['vps_hoster_id'] !== (string) $row['vps_hoster_id'] || $row['hosting_type'] !== 'vps')) {
                        throw new RuntimeException('Inconsistent website server relation');
                    }
                    if ($field === 'registrar_account_id' && (string) $ids[$target][$ref]['domain_registrar_id'] !== (string) $row['domain_registrar_id']) {
                        throw new RuntimeException('Inconsistent registrar relation');
                    }
                }
                $ids[$table][$id] = $row;
            }
        }
    }

    private function avatar(VkAccount $record, User $user, array &$data, int &$total): void
    {
        foreach (['private_image','image'] as $field) {
            $path = $record->getRawOriginal($field);
            if (! is_string($path) || $path === '') continue;
            if ($field === 'image' && preg_match('~^https?://~i', $path)) {
                $data['warnings'][] = "VK #{$record->id}: внешний аватар сохранён как ссылка, без скачивания.";
                continue;
            }
            $disk = $field === 'private_image' ? 'local' : 'public';
            $valid = ! preg_match('~(^/|\\\\|[\x00-\x1f]|(?:^|/)\.\.?(/|$)|:)~', $path)
                && ($field !== 'private_image' || str_starts_with($path, 'vk-avatars/'.$user->id.'/'))
                && ($field !== 'image' || config('filament.default_filesystem_disk') === 'public');
            if (! $valid || ! Storage::disk($disk)->exists($path)) {
                $data['warnings'][] = "VK #{$record->id}: локальный аватар {$field} недоступен.";
                continue;
            }
            if (Storage::disk($disk)->size($path) > self::MAX_IMAGE) throw new RuntimeException('Avatar too large');
            $bytes = Storage::disk($disk)->get($path);
            $extension = is_string($bytes) ? self::imageExtension($bytes) : null;
            if ($extension === null) {
                $data['warnings'][] = "VK #{$record->id}: аватар {$field} не является поддерживаемым изображением.";
                continue;
            }
            $total += strlen($bytes);
            if ($total > self::MAX_BYTES / 2) throw new RuntimeException('Attachments too large');
            $data['attachments'][] = ['table'=>'vk_accounts','id'=>$record->id,'field'=>$field,'name'=>'vk-'.$record->id.'-'.$field.'.'.$extension,'base64'=>base64_encode($bytes)];
        }
    }

    public static function imageExtension(string $bytes): ?string
    {
        if (strlen($bytes) > self::MAX_IMAGE) return null;
        $info = @getimagesizefromstring($bytes);
        return match ($info['mime'] ?? null) {
            'image/jpeg'=>'jpg', 'image/png'=>'png', 'image/gif'=>'gif', 'image/webp'=>'webp', default=>null,
        };
    }

    public function json(#[\SensitiveParameter] array $data): string
    {
        $json = json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        if (strlen($json) > self::MAX_BYTES) throw new RuntimeException('Backup too large');
        return $json;
    }
}
