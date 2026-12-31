<?php

namespace App\Services\Backups;

use App\Models\{DomainRegistrar, User};
use App\Services\Registrars\RegistrarDrivers;
use Illuminate\Support\Facades\{DB, Storage};
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

final class BackupRestore
{
    public function restore(User $user, #[\SensitiveParameter] array $data, bool $allowSecrets): array
    {
        BackupSchema::assertCoverage();
        $data = $this->upgrade($data);
        $this->validate($data, $allowSecrets);
        $data['tables']['phone_numbers'] = PersonalBackup::adaptersFirst($data['tables']['phone_numbers']);
        app(PersonalBackup::class)->checkLinks($data);
        $written = [];
        try {
            return DB::transaction(function () use ($user, $data, &$written) {
                // Serialize restores for this owner. Never trust an exported owner or primary key.
                User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
                $map = $counts = [];
                $images = [];
                foreach ($data['attachments'] as $attachment) {
                    $images[$attachment['id']][$attachment['field']] = $attachment;
                }
                foreach (BackupSchema::MODULES as $table => [$model, , , , $links]) {
                    $map[$table] = [];
                    $counts[$table] = 0;
                    foreach ($data['tables'][$table] as $row) {
                        $old = $row['id'];
                        unset($row['id']);
                        foreach ($links as $field => $target) {
                            if ($row[$field] !== null) $row[$field] = $map[$target][$row[$field]];
                        }
                        if ($table === 'domain_registrars') {
                            $existing = DomainRegistrar::query()->where('name', $row['name'])->first();
                            if ($existing) {
                                if ($existing->api_driver !== $row['api_driver']) throw new RuntimeException('Registrar driver conflict');
                                $map[$table][$old] = $existing->id;
                                continue;
                            }
                            if (! $user->isSuperAdmin()) throw new RuntimeException('Missing shared registrar');
                        } elseif ($table === 'cms_platforms') {
                            $existing = \App\Models\CmsPlatform::query()->where('name', $row['name'])->first();
                            if ($existing) {
                                if ($existing->category !== $row['category']) throw new RuntimeException('CMS category conflict');
                                $map[$table][$old] = $existing->id;
                                continue;
                            }
                            if (! $user->isSuperAdmin()) throw new RuntimeException('Missing shared CMS');
                        } else {
                            $row['user_id'] = $user->id;
                        }
                        if ($table === 'email_domains') {
                            $existing=\App\Models\EmailDomain::query()->ownedBy($user)->where('name',$row['name'])->first();
                            if ($existing) {
                                if ($existing->webmail_host!==$row['webmail_host']) throw new RuntimeException('Mail domain settings conflict');
                                $map[$table][$old]=$existing->id; continue;
                            }
                        }
                        if ($table === 'registrar_accounts') {
                            $row['credentials'] = $row['credentials'] ?? [];
                            $row['browser_password'] = $row['browser_password'] ?? null;
                        } elseif ($table === 'email_accounts') {
                            $row['password'] = $row['password'] ?? '';
                        } elseif (in_array($table, ['vps_hosters', 'vps_server_accounts', 'phone_numbers', 'website_accounts', 'website_databases'], true)) {
                            $row['password'] = $row['password'] ?? null;
                        } elseif ($table === 'telegram_api_settings') {
                            $existing = \App\Models\TelegramApiSetting::query()->ownedBy($user)->first();
                            $row['api_id'] = $row['api_id'] ?? null;
                            $row['api_hash'] = $row['api_hash'] ?? null;
                            if ($existing) {
                                if ($row['api_id'] !== null && ($existing->api_id !== $row['api_id'] || $existing->api_hash !== $row['api_hash'])) {
                                    if ($existing->api_id !== null || $existing->api_hash !== null ||
                                        \App\Models\TelegramAccountSession::query()->ownedBy($user)->exists()) throw new RuntimeException('Telegram API settings conflict');
                                    $existing->fill(['api_id'=>$row['api_id'],'api_hash'=>$row['api_hash']])->save();
                                }
                                $map[$table][$old] = $existing->id;
                                continue;
                            }
                        } elseif ($table === 'telegram_bots') {
                            $row = array_replace($row, ['api_status'=>null,'checked_at'=>null]);
                            $row['bot_token'] = $row['bot_token'] ?? null;
                        } elseif ($table === 'telegram_accounts') {
                            $row['cloud_password'] = $row['cloud_password'] ?? null;
                            $row['local_passcode'] = $row['local_passcode'] ?? null;
                        } elseif ($table === 'ok_account_tokens') {
                            $row = array_replace($row, array_fill_keys(['status','checked_at','check_error'],null));
                            if (!$data['secrets']) $row['access_token']=$row['refresh_token']=$row['session_secret_key']=null;
                            if (empty($row['access_token'])) $row['is_primary']=null;
                        } elseif ($table === 'vk_account_tokens') {
                            $row = array_replace($row, array_fill_keys(['status','checked_at','check_error','refresh_attempted_at','refresh_error','permissions_mask','permissions_checked_at','permissions_error'],null));
                            if (!$data['secrets'] || empty($row['access_token'])) { $row['is_primary']=null; $row['access_token']=$row['refresh_token']=$row['device_id']=null; }
                        } elseif ($table === 'vk_accounts') {
                            // A restored token must be verified again on this installation.
                            $row = array_replace($row, array_fill_keys(['token_status','token_checked_at','token_error','stats_attempted_at'],null), ['check_token'=>false]);
                            if (! $data['secrets']) {
                                $row['pass'] = null;
                                $row['token'] = '';
                                $row['check_token'] = false;
                            }
                            // Never restore filesystem paths from an untrusted archive.
                            $row['private_image'] = null;
                            $row['image'] = is_string($row['image']) && preg_match('~^https?://~i', $row['image']) ? $row['image'] : null;
                            $image = $images[$old]['private_image'] ?? $images[$old]['image'] ?? null;
                            if ($image) {
                                $bytes = base64_decode($image['base64'], true);
                                $path = 'vk-avatars/'.$user->id.'/'.Str::uuid().'.'.PersonalBackup::imageExtension($bytes);
                                $written[] = $path;
                                if (! Storage::disk('local')->put($path, $bytes, ['visibility'=>'private'])) throw new RuntimeException('Cannot write avatar');
                                $row['private_image'] = $path;
                            }
                        }
                        $record = new $model;
                        $record->forceFill($row);
                        $record->save();
                        $map[$table][$old] = $record->id;
                        $counts[$table]++;
                    }
                }
                return $counts;
            });
        } catch (Throwable $e) {
            foreach ($written as $path) {
                try { Storage::disk('local')->delete($path); } catch (Throwable) { /* no secret/path in logs */ }
            }
            throw $e;
        }
    }

    // v1 predates VPS, v2 predates mobile inventory, v3 predates websites.
    private function upgrade(#[\SensitiveParameter] array $data): array
    {
        $version = $data['version'] ?? null;
        if (in_array($version,[1,2,3,4,5,6,7],true)) {
            $data=$this->upgradeTo7($data);
            foreach (BackupSchema::VK_TASK_DEFAULTS as $table=>$defaults) {
                if (!is_array($data['tables'][$table]??null)) throw new RuntimeException('Invalid VK backup');
                foreach ($data['tables'][$table] as &$row) {
                    if (!is_array($row) || array_intersect_key($row,$defaults)) throw new RuntimeException('Invalid legacy VK row');
                    $row += $defaults;
                }
                unset($row);
            }
            $data['version']=8;
        }
        if (($data['version'] ?? null) === 8) {
            foreach (BackupSchema::BROWSER_TABLES as $table) {
                if (!is_array($data['tables'][$table] ?? null)) throw new RuntimeException('Invalid browser backup');
                $defaults = ['browser_enabled'=>true, 'browser_url'=>null];
                if ($table === 'registrar_accounts') {
                    $defaults['browser_login'] = null;
                    if ($data['secrets'] ?? false) $defaults['browser_password'] = null;
                }
                foreach ($data['tables'][$table] as &$row) {
                    if (!is_array($row) || array_intersect_key($row, $defaults)) throw new RuntimeException('Invalid legacy browser row');
                    $row += $defaults;
                }
                unset($row);
            }
            $data['version'] = 9;
        }
        if (($data['version'] ?? null) === 9) {
            if (!is_array($data['tables']['email_accounts'] ?? null) || array_key_exists('email_domains',$data['tables'])) throw new RuntimeException('Invalid legacy mail backup');
            $data['tables']['email_domains']=[];
            $domains=[];
            foreach($data['tables']['email_accounts'] as &$row) {
                if (!is_array($row) || !is_string($row['login']??null) || array_key_exists('email_domain_id',$row)) throw new RuntimeException('Invalid legacy mail row');
                $name=\App\Models\EmailDomain::fromAddress($row['login']);
                if ($name!==null && !isset($domains[$name])) {
                    $id=count($domains)+1; $domains[$name]=$id;
                    $data['tables']['email_domains'][]=['id'=>$id,'name'=>$name,'webmail_host'=>null,'created_at'=>$row['created_at']??null,'updated_at'=>$row['updated_at']??null];
                }
                $row['email_domain_id']=$domains[$name]??null;
            }
            unset($row);
            $data['version']=10;
        }
        if (($data['version'] ?? null) === 10) {
            if (!is_array($data['tables']['vk_accounts'] ?? null) || array_key_exists('vk_account_groups', $data['tables'])) throw new RuntimeException('Invalid legacy groups backup');
            foreach ($data['tables']['vk_accounts'] as &$row) {
                if (!is_array($row) || array_key_exists('groups_synced_at', $row)) throw new RuntimeException('Invalid legacy VK row');
                $row['groups_synced_at'] = null;
            }
            unset($row);
            $data['tables']['vk_account_groups'] = [];
            $data['version'] = 11;
        }
        if (($data['version'] ?? null) === 11) {
            if (!is_array($data['tables']['vk_accounts'] ?? null)) throw new RuntimeException('Invalid legacy VK backup');
            foreach ($data['tables']['vk_accounts'] as &$row) {
                if (!is_array($row) || array_key_exists('phone_number_id',$row)) throw new RuntimeException('Invalid legacy VK phone relation');
                $row['phone_number_id'] = null;
            }
            unset($row);
            $data['version'] = 12;
        }
        if (($data['version'] ?? null) === 12) {
            if (!is_array($data['tables'] ?? null)) throw new RuntimeException('Invalid legacy backup');
            foreach (BackupSchema::OK_TABLES as $table) {
                if (array_key_exists($table,$data['tables'])) throw new RuntimeException('Unexpected OK table in legacy backup');
                $data['tables'][$table]=[];
            }
            $data['version']=13;
        }
        if (($data['version'] ?? null) === 13) {
            if (!is_array($data['tables'] ?? null) || array_key_exists('hestia_connections', $data['tables'])) throw new RuntimeException('Invalid legacy Hestia backup');
            $data['tables']['hestia_connections'] = [];
            $data['version'] = 14;
        }
        if (($data['version'] ?? null) === 14) {
            foreach (['email_domains'=>['hestia_connection_id'=>null,'hestia_user'=>null,'hestia_status'=>null], 'email_accounts'=>['hestia_status'=>null]] as $table=>$defaults) {
                if (!is_array($data['tables'][$table]??null)) throw new RuntimeException('Invalid legacy mail backup');
                foreach ($data['tables'][$table] as &$row) {
                    if (!is_array($row) || array_intersect_key($row,$defaults)) throw new RuntimeException('Invalid legacy mail row');
                    $row += $defaults;
                }
                unset($row);
            }
            $data['version']=15;
        }
        if (($data['version'] ?? null) === 15) {
            if (!is_array($data['tables'] ?? null)) throw new RuntimeException('Invalid legacy Telegram backup');
            foreach (BackupSchema::TELEGRAM_TABLES as $table) {
                if (array_key_exists($table,$data['tables'])) throw new RuntimeException('Unexpected Telegram table in legacy backup');
                $data['tables'][$table] = [];
            }
            $data['version'] = 16;
        }
        if (($data['version'] ?? null) === 16) {
            if (!is_array($data['tables'] ?? null)) throw new RuntimeException('Invalid legacy Telegram backup');
            foreach (BackupSchema::TELEGRAM_V17_TABLES as $table) {
                if (array_key_exists($table,$data['tables'])) throw new RuntimeException('Unexpected Telegram table in legacy backup');
                $data['tables'][$table] = [];
            }
            $data['version'] = 17;
        }
        if (($data['version'] ?? null) === 17) {
            if (!is_array($data['tables']['telegram_accounts'] ?? null)) throw new RuntimeException('Invalid legacy Telegram backup');
            foreach ($data['tables']['telegram_accounts'] as &$row) {
                if (!is_array($row) || array_key_exists('profile_name',$row) || array_key_exists('is_premium',$row)) throw new RuntimeException('Invalid legacy Telegram account');
                $row += ['profile_name'=>null,'is_premium'=>null];
            }
            unset($row);
            $data['version'] = 18;
        }
        return $data;
    }

    private function upgradeTo7(#[\SensitiveParameter] array $data): array
    {
        $version = $data['version'] ?? null;
        if ($version === 6) {
            if (!is_array($data['tables']['vk_applications'] ?? null) || !is_array($data['tables']['vk_account_tokens'] ?? null)) throw new RuntimeException('Invalid VK backup');
            $modes = [];
            foreach ($data['tables']['vk_applications'] as $row) {
                if (!is_array($row) || !$this->id($row['id'] ?? null) || !in_array($row['mode'] ?? null,['classic','vkid'],true)) throw new RuntimeException('Invalid VK application');
                $modes[$row['id']] = $row['mode'];
            }
            foreach ($data['tables']['vk_account_tokens'] as &$row) {
                if (!is_array($row) || !$this->id($row['vk_application_id'] ?? null) || array_key_exists('auth_mode',$row) || array_key_exists('requested_scope',$row)) throw new RuntimeException('Invalid VK token');
                $row['auth_mode'] = $modes[$row['vk_application_id']] ?? 'unknown';
                $row['requested_scope'] = null;
            }
            unset($row);
            $data['version'] = 7;
            return $data;
        }
        if (! in_array($version, [1, 2, 3, 4, 5], true)) return $data;
        $added = [...BackupSchema::OAUTH_TABLES, ...($version < 4 ? BackupSchema::WEBSITE_TABLES : []), ...($version < 3 ? BackupSchema::MOBILE_TABLES : []), ...($version === 1 ? BackupSchema::VPS_TABLES : [])];
        $legacy = array_diff_key(BackupSchema::MODULES, array_flip([...$added, 'email_domains', 'vk_account_groups', 'hestia_connections', ...BackupSchema::OK_TABLES, ...BackupSchema::TELEGRAM_TABLES, ...BackupSchema::TELEGRAM_V17_TABLES]));
        if (! is_bool($data['secrets'] ?? null) || ! is_array($data['tables'] ?? null) || array_diff_key($legacy, $data['tables']) || array_diff_key($data['tables'], $legacy)
            || ! is_array($data['tables']['phone_numbers']) || ! array_is_list($data['tables']['phone_numbers'])) {
            throw new RuntimeException('Unsupported backup format');
        }
        if ($version < 3) {
            $oldFields = array_flip(['id','number','operator','created_at','updated_at']);
            foreach ($data['tables']['phone_numbers'] as &$row) {
                if (! is_array($row) || array_diff_key($oldFields, $row) || array_diff_key($row, $oldFields)) throw new RuntimeException('Invalid backup row');
                $row += BackupSchema::MOBILE_NUMBER_DEFAULTS;
                if ($data['secrets']) $row['password'] = null;
            }
            unset($row);
        }
        foreach ($added as $table) $data['tables'][$table] = [];
        if ($version < 5) foreach (BackupSchema::MONITOR_DEFAULTS as $table=>$defaults) {
            if (! is_array($data['tables'][$table]) || ! array_is_list($data['tables'][$table])) throw new RuntimeException('Invalid legacy table');
            $oldFields = array_diff_key(array_flip(BackupSchema::columns($table,$data['secrets'])),$defaults,BackupSchema::VK_TASK_DEFAULTS[$table]??[], array_flip(['browser_enabled','browser_url','groups_synced_at','phone_number_id']));
            foreach ($data['tables'][$table] as &$row) {
                if (! is_array($row) || array_diff_key($row,$oldFields) || array_diff_key($oldFields,$row)) throw new RuntimeException('Invalid legacy row');
                $row += $defaults;
            }
            unset($row);
        }
        $data['version'] = 7;
        return $data;
    }

    private function validate(#[\SensitiveParameter] array $data, bool $allowSecrets): void
    {
        if (($data['format'] ?? null) !== 'personal-data' || ($data['version'] ?? null) !== BackupSchema::VERSION
            || ! is_bool($data['secrets'] ?? null) || ($data['secrets'] && ! $allowSecrets)
            || ! is_array($data['tables'] ?? null) || ! is_array($data['attachments'] ?? null)
            || array_diff_key($data['tables'], BackupSchema::MODULES) || array_diff_key(BackupSchema::MODULES, $data['tables'])) {
            throw new RuntimeException('Unsupported backup format');
        }
        $count = 0;
        foreach (BackupSchema::MODULES as $table => [, , , , $links]) {
            if (! is_array($data['tables'][$table]) || ! array_is_list($data['tables'][$table])) throw new RuntimeException('Invalid table');
            $columns = array_flip(BackupSchema::columns($table, $data['secrets']));
            if ($table === 'telegram_api_settings' && count($data['tables'][$table])>1) throw new RuntimeException('Duplicate Telegram API settings');
            foreach ($data['tables'][$table] as $row) {
                if (++$count > 100000 || ! is_array($row) || array_diff_key($row, $columns) || array_diff_key($columns, $row) || ! $this->id($row['id'])) throw new RuntimeException('Invalid backup row');
                foreach ($row as $key => $value) {
                    if ($key === 'credentials') {
                        if (! is_array($value)) throw new RuntimeException('Invalid credentials');
                        foreach ($value as $k => $v) {
                            if (! is_string($k) || ! is_string($v) || strlen($v) > 16384) throw new RuntimeException('Invalid credential');
                        }
                    } elseif (! is_scalar($value) && $value !== null) throw new RuntimeException('Invalid field');
                    if (isset($links[$key]) && ! ($value === null && BackupSchema::nullableLink($table, $key)) && ! $this->id($value)) throw new RuntimeException('Invalid reference');
                    if (is_string($value) && strlen($value) > 65535) throw new RuntimeException('Field too long');
                }
                if ($table === 'domain_registrars' && $row['api_driver'] !== null && ! array_key_exists($row['api_driver'], RegistrarDrivers::options())) throw new RuntimeException('Unsupported driver');
                foreach (match ($table) {
                    'telegram_accounts'=>['name'], 'hestia_connections'=>['label','panel_url'], 'domain_registrars'=>['name'], 'registrar_accounts'=>['label'], 'domains'=>['name'], 'email_domains'=>['name'], 'email_accounts'=>['login'], 'phone_numbers'=>['type'], 'persons'=>['name'], 'mobile_devices'=>['name'], 'vk_accounts'=>['vkid'], 'ok_applications'=>['name','client_id'], 'vk_account_groups'=>['name'], 'vk_applications'=>['name','client_id','mode','api_version'], 'vps_hosters'=>['name'], 'vps_servers'=>['name','currency'], 'vps_server_accounts'=>['login'], 'cms_platforms'=>['name','category'], 'websites'=>['name','url','status'], 'website_accounts'=>['login'], 'website_databases'=>['name','engine'], default=>[],
                } as $field) {
                    if (! is_string($row[$field]) || trim($row[$field]) === '') throw new RuntimeException('Missing identity');
                }
                if ($table === 'telegram_api_settings' && $data['secrets']) {
                    if (($row['api_id'] !== null || $row['api_hash'] !== null) &&
                        (!\App\Models\TelegramApiSetting::validId($row['api_id']) || !\App\Models\TelegramApiSetting::validHash($row['api_hash']))) throw new RuntimeException('Invalid Telegram API credentials');
                }
                if ($table === 'telegram_communities') {
                    if (!$this->id($row['peer_id']) || !in_array($row['peer_kind'],['channel','chat'],true) ||
                        !array_key_exists((string)$row['kind'],\App\Models\TelegramCommunity::KINDS) ||
                        ($row['peer_kind']==='chat' && $row['kind']!=='group') ||
                        !array_key_exists((string)$row['role'],\App\Models\TelegramCommunity::ROLES) ||
                        !is_string($row['title']) || trim($row['title'])==='' || mb_strlen($row['title'])>255 ||
                        ($row['username']!==null && (!is_string($row['username']) || !preg_match('/^[A-Za-z0-9_]{1,64}$/D',$row['username']))) ||
                        ($row['notes']!==null && (!is_string($row['notes']) || mb_strlen($row['notes'])>16000))) throw new RuntimeException('Invalid Telegram community');
                }
                if ($table === 'telegram_accounts' || $table === 'telegram_bots') {
                    if ($row['name'] !== null && (!is_string($row['name']) || mb_strlen($row['name']) > 255)) throw new RuntimeException('Invalid Telegram name');
                    if ($row['username'] !== null && (!is_string($row['username']) || !preg_match('/^[A-Za-z0-9_]{1,64}$/D',$row['username']))) throw new RuntimeException('Invalid Telegram username');
                    $identity = $table === 'telegram_accounts' ? 'telegram_id' : 'bot_id';
                    if ($row[$identity] !== null && !$this->id($row[$identity])) throw new RuntimeException('Invalid Telegram ID');
                    if ($row['notes'] !== null && (!is_string($row['notes']) || mb_strlen($row['notes']) > 16000)) throw new RuntimeException('Invalid Telegram notes');
                    if ($data['secrets']) foreach (BackupSchema::MODULES[$table][3] as $secret) {
                        if ($row[$secret] !== null && (!is_string($row[$secret]) || mb_strlen($row[$secret]) > 4096)) throw new RuntimeException('Invalid Telegram secret');
                    }
                    if ($table === 'telegram_accounts' && (($row['profile_name'] !== null && (!is_string($row['profile_name']) || mb_strlen($row['profile_name']) > 255)) || ($row['is_premium'] !== null && !is_bool($row['is_premium'])))) throw new RuntimeException('Invalid Telegram profile');
                    if ($table === 'telegram_bots') {
                        if ($row['label'] !== null && (!is_string($row['label']) || mb_strlen($row['label']) > 255)) throw new RuntimeException('Invalid Telegram bot label');
                        if ($row['description'] !== null && (!is_string($row['description']) || mb_strlen($row['description']) > 512)) throw new RuntimeException('Invalid Telegram description');
                        if ($row['short_description'] !== null && (!is_string($row['short_description']) || mb_strlen($row['short_description']) > 120)) throw new RuntimeException('Invalid Telegram short description');
                        if ($row['api_status'] !== null && !array_key_exists((string)$row['api_status'],\App\Models\TelegramBot::STATUSES)) throw new RuntimeException('Invalid Telegram status');
                        if ($data['secrets'] && $row['bot_token'] !== null && !\App\Models\TelegramBot::validToken($row['bot_token'])) throw new RuntimeException('Invalid Telegram token');
                    }
                }
                if ($table === 'hestia_connections') {
                    if (mb_strlen($row['label']) > 255 || \App\Services\Hestia\HestiaClient::endpoint($row['panel_url']) !== $row['panel_url']) throw new RuntimeException('Invalid Hestia connection');
                    if ($data['secrets']) foreach (['access_key'=>512,'secret_key'=>1024] as $key=>$max) {
                        if ($row[$key] !== null && (!is_string($row[$key]) || strlen($row[$key]) > $max)) throw new RuntimeException('Invalid Hestia key');
                    }
                }
                if ($table === 'phone_numbers' && (! array_key_exists($row['type'], \App\Models\PhoneNumber::TYPES) || ($row['number'] !== null && ! is_string($row['number'])))) throw new RuntimeException('Invalid SIM record');
                if (in_array($table, BackupSchema::BROWSER_TABLES,true)) {
                    if (!in_array($row['browser_enabled'],[true,false,0,1,'0','1'],true) || ($row['browser_url'] !== null && (!is_string($row['browser_url']) || \App\Services\BrowserAccess\Accounts::origin($row['browser_url']) === null))) throw new RuntimeException('Invalid browser settings');
                    if ($table === 'registrar_accounts' && ($row['browser_login'] !== null && (!is_string($row['browser_login']) || strlen($row['browser_login'])>1020))) throw new RuntimeException('Invalid browser login');
                    if ($table === 'registrar_accounts' && $data['secrets'] && $row['browser_password'] !== null && (!is_string($row['browser_password']) || strlen($row['browser_password'])>16384)) throw new RuntimeException('Invalid browser password');
                }
                if ($table === 'email_domains' && (\App\Models\EmailDomain::normalizeHost($row['name']) !== $row['name'] || ($row['webmail_host'] !== null && (!is_string($row['webmail_host']) || \App\Models\EmailDomain::normalizeHost($row['webmail_host'],true) !== $row['webmail_host'])))) throw new RuntimeException('Invalid email domain');
                if ($table === 'email_accounts' && $data['secrets'] && ! is_string($row['password'])) throw new RuntimeException('Invalid password');
                if (in_array($table, ['vps_hosters', 'vps_server_accounts', 'phone_numbers', 'website_accounts', 'website_databases'], true) && $data['secrets'] && $row['password'] !== null && (! is_string($row['password']) || strlen($row['password']) > 16384)) throw new RuntimeException('Invalid password');
                if ($table === 'ok_accounts' && (!is_string($row['okid']) || mb_strlen($row['okid'])>255 ||
                    ($row['legacy_id']===null && trim($row['okid'])==='') ||
                    ($row['legacy_id']!==null && !$this->id($row['legacy_id'])))) throw new RuntimeException('Invalid OK identity');
                if ($table === 'ok_applications' && !ctype_digit($row['client_id'])) throw new RuntimeException('Invalid OK application');
                if ($table === 'ok_account_tokens' && (!array_key_exists((string)$row['source'],\App\Models\OkAccountToken::SOURCES) || !in_array($row['is_primary'],[null,true,1,'1'],true))) throw new RuntimeException('Invalid OK token metadata');
                if ($data['secrets'] && in_array($table,BackupSchema::OK_TABLES,true)) foreach (BackupSchema::MODULES[$table][3] as $secret) {
                    if ($row[$secret] !== null && !is_string($row[$secret])) throw new RuntimeException('Invalid OK secret');
                }
                if ($table === 'vk_applications' && (!in_array($row['mode'],['classic','vkid'],true) || !ctype_digit((string)$row['client_id']))) throw new RuntimeException('Invalid VK application');
                if ($table === 'vk_account_tokens' && (!array_key_exists((string)$row['auth_mode'], \App\Models\VkAccountToken::AUTH_MODES) || ($row['requested_scope'] !== null && !is_string($row['requested_scope'])))) throw new RuntimeException('Invalid VK token metadata');
                if ($table === 'vk_accounts' && (!in_array($row['friend_token_policy'],['auto','selected','off'],true) || !in_array($row['stats_auto_enabled'],[true,false,0,1,'0','1'],true))) throw new RuntimeException('Invalid VK task settings');
                if ($table === 'vk_account_tokens' && (!array_key_exists((string)$row['source'],\App\Models\VkAccountToken::SOURCES) || !in_array($row['for_friends'],[null,true,1,'1'],true))) throw new RuntimeException('Invalid VK token source or task');
                if ($table === 'vk_account_tokens' && !in_array($row['is_primary'],[null,true,1,'1'],true)) throw new RuntimeException('Invalid primary token');
                if ($table === 'vk_accounts' && $data['secrets'] && ! is_string($row['token'])) throw new RuntimeException('Invalid token');
                if ($table === 'vk_account_groups') {
                    $validNumber = fn ($value) => (is_int($value) || is_string($value)) && preg_match('/^(0|[1-9][0-9]{0,17})$/D', (string)$value) === 1;
                    if (!$this->id($row['vk_group_id']) || mb_strlen($row['name']) > 255
                        || ($row['members_count'] !== null && !$validNumber($row['members_count']))
                        || ($row['group_type'] !== null && !array_key_exists((string)$row['group_type'], \App\Models\VkAccountGroup::TYPES))
                        || ($row['visibility'] !== null && !array_key_exists((string)$row['visibility'], \App\Models\VkAccountGroup::VISIBILITIES))
                        || ($row['group_role'] !== null && !array_key_exists((string)$row['group_role'], \App\Models\VkAccountGroup::ROLES))
                        || ($row['screen_name'] !== null && (!is_string($row['screen_name']) || strlen($row['screen_name']) > 255 || !preg_match('/^[A-Za-z0-9_.-]+$/D',$row['screen_name'])))
                        || ($row['activity'] !== null && (!is_string($row['activity']) || mb_strlen($row['activity']) > 255))
                        || !in_array($row['verified'], [null,true,false,0,1,'0','1'],true)) throw new RuntimeException('Invalid VK group row');
                }

            }
        }
        $ids = array_fill_keys(array_map(fn ($r) => $r['id'], $data['tables']['vk_accounts']), true);
        $seen = [];
        $total = 0;
        foreach ($data['attachments'] as $a) {
            if (! is_array($a) || ($a['table'] ?? null) !== 'vk_accounts' || ! $this->id($a['id'] ?? null) || ! isset($ids[$a['id']]) || ! in_array($a['field'] ?? null, ['image','private_image'], true) || ! is_string($a['base64'] ?? null)) throw new RuntimeException('Invalid attachment');
            if (isset($seen[$a['id']][$a['field']])) throw new RuntimeException('Duplicate attachment');
            $seen[$a['id']][$a['field']] = true;
            $bytes = base64_decode($a['base64'], true);
            if ($bytes === false || PersonalBackup::imageExtension($bytes) === null || ($total += strlen($bytes)) > PersonalBackup::MAX_BYTES / 2) throw new RuntimeException('Invalid image');
        }
    }

    private function id(mixed $id): bool
    {
        return (is_int($id) || is_string($id)) && preg_match('/^[1-9][0-9]{0,17}$/D', (string) $id) === 1;
    }
}
