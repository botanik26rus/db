<?php

namespace App\Services\Hestia;

use App\Models\{CmsPlatform, User, VpsHoster, VpsServer, Website};
use App\Support\DomainName;
use Illuminate\Support\Facades\{DB, Gate};

final class HestiaWebsiteImporter
{
    public const MAX_DOMAINS = 10000;

    public function import(
        User $owner,
        string $panelUrl,
        #[\SensitiveParameter] string $accessKey,
        #[\SensitiveParameter] string $secretKey,
        ?string $onlyUser = null,
        ?int $serverId = null,
        array $defaults = [],
    ): array {
        Gate::forUser($owner)->authorize('create', Website::class);
        $preset = $this->prepareDefaults($owner, $serverId, $defaults);

        $client = HestiaClient::connect($panelUrl, $accessKey, $secretKey);
        $onlyUser = trim((string) $onlyUser);
        $users = $onlyUser !== '' ? [HestiaClient::user($onlyUser)] : $client->users();

        // All network reads finish before the database transaction starts.
        $rows = [];
        $seen = [];
        $skipped = 0;
        foreach ($users as $user) {
            foreach ($client->domains($user) as $domain => $record) {
                if (! is_string($domain) || ! is_array($record)) {
                    ++$skipped;
                    continue;
                }
                $row = $this->remoteSite($user, $domain, $record);
                if ($row === null || isset($seen[$row['name']])) {
                    ++$skipped;
                    continue;
                }
                if (count($rows) >= self::MAX_DOMAINS) {
                    throw new HestiaException('Импорт ограничен 10 000 сайтами за одну операцию.');
                }
                $seen[$row['name']] = true;
                $rows[] = $row;
            }
        }

        return DB::transaction(function () use ($owner, $rows, $skipped, $preset): array {
            User::query()->whereKey($owner->id)->lockForUpdate()->firstOrFail();
            $counts = ['created' => 0, 'updated' => 0, 'unchanged' => 0, 'skipped' => $skipped];
            $existing = [];

            foreach ($owner->websites()->get() as $site) {
                $key = self::siteKey($site->url);
                if ($key === null) {
                    continue;
                }
                // Ambiguous manual duplicates are never selected automatically.
                $existing[$key] = array_key_exists($key, $existing) ? null : $site;
            }

            foreach ($rows as $row) {
                $key = self::siteKey($row['url']);
                if ($key !== null && array_key_exists($key, $existing)) {
                    $site = $existing[$key];
                    if (! $site instanceof Website) {
                        ++$counts['skipped'];
                        continue;
                    }

                    $changes = ['url' => $row['url'], 'status' => $row['status']];
                    if ($row['file_path'] !== null) {
                        $changes['file_path'] = $row['file_path'];
                    }
                    $site->fill($changes);
                    if ($site->isDirty()) {
                        $site->save();
                        ++$counts['updated'];
                    } else {
                        ++$counts['unchanged'];
                    }
                    continue;
                }

                $attributes = [
                    'name' => $row['name'],
                    'url' => $row['url'],
                    'status' => $row['status'],
                    'file_path' => $row['file_path'],
                    'started_on' => $row['started_on'],
                    'notes' => $row['notes'],
                    ...$preset['attributes'],
                ];
                if ($preset['notes'] !== null) {
                    $attributes['notes'] = $preset['notes']."\n\n".$row['notes'];
                }
                $site = $owner->websites()->create($attributes);
                $existing[$key] = $site;
                ++$counts['created'];
            }

            return $counts;
        }, 3);
    }

    private function prepareDefaults(User $owner, ?int $serverId, array $defaults): array
    {
        $attributes = [];

        $cmsId = $defaults['cms_platform_id'] ?? null;
        if ($cmsId !== null && $cmsId !== '') {
            if ((! is_int($cmsId) && ! (is_string($cmsId) && ctype_digit($cmsId)))
                || ! CmsPlatform::query()->whereKey((int) $cmsId)->exists()) {
                throw new HestiaException('Выберите существующую CMS / платформу.');
            }
            $attributes['cms_platform_id'] = (int) $cmsId;
        }

        $hosterId = $defaults['vps_hoster_id'] ?? null;
        if ($hosterId !== null && $hosterId !== '') {
            if ((! is_int($hosterId) && ! (is_string($hosterId) && ctype_digit($hosterId)))
                || ! VpsHoster::query()->ownedBy($owner)->whereKey((int) $hosterId)->exists()) {
                throw new HestiaException('Выберите хостера, принадлежащего текущему пользователю.');
            }
            $attributes['vps_hoster_id'] = (int) $hosterId;
        }

        $hostingType = $defaults['hosting_type'] ?? null;
        if ($hostingType !== null && $hostingType !== '') {
            if (! is_string($hostingType) || ! array_key_exists($hostingType, Website::TYPES)) {
                throw new HestiaException('Выберите корректный тип размещения.');
            }
            $attributes['hosting_type'] = $hostingType;
        }

        $version = self::text($defaults['platform_version'] ?? null, 256);
        if (($defaults['platform_version'] ?? null) !== null && ($defaults['platform_version'] ?? null) !== ''
            && ($version === null || mb_strlen($version) > 255)) {
            throw new HestiaException('Версия CMS / платформы должна быть не длиннее 255 символов.');
        }
        if ($version !== null) {
            $attributes['platform_version'] = $version;
        }

        $notes = $defaults['notes'] ?? null;
        if ($notes !== null && $notes !== '') {
            if (! is_string($notes)) {
                throw new HestiaException('Общая заметка должна быть текстом.');
            }
            $notes = str_replace(["\r\n", "\r"], "\n", trim($notes));
            if ($notes === '' || mb_strlen($notes) > 12000 || preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/', $notes)) {
                throw new HestiaException('Общая заметка должна быть не длиннее 12 000 символов и содержать только допустимый текст.');
            }
        } else {
            $notes = null;
        }

        if ($serverId !== null) {
            if (! VpsServer::query()->ownedBy($owner)->whereKey($serverId)->exists()) {
                throw new HestiaException('Выберите VPS-сервер, принадлежащий текущему пользователю.');
            }
            unset($attributes['vps_hoster_id']);
            $attributes['vps_server_id'] = $serverId;
            $attributes['hosting_type'] = 'vps';
        }

        return ['attributes' => $attributes, 'notes' => $notes];
    }

    private function remoteSite(string $user, string $domain, array $record): ?array
    {
        $name = DomainName::normalize($domain);
        if ($name === null) {
            return null;
        }

        $https = ($record['SSL'] ?? null) === 'yes';
        $notes = ['Импортировано из HestiaCP.', 'Пользователь HestiaCP: '.$user.'.'];
        foreach (['IP' => 'IP', 'ALIAS' => 'Алиасы', 'BACKEND' => 'Backend'] as $field => $label) {
            $value = self::text($record[$field] ?? null, 1000);
            if ($value !== null) {
                $notes[] = $label.': '.$value.'.';
            }
        }

        return [
            'name' => $name,
            'url' => ($https ? 'https' : 'http').'://'.$name,
            'status' => ($record['SUSPENDED'] ?? null) === 'yes' ? 'disabled' : 'active',
            'file_path' => self::text($record['DOCUMENT_ROOT'] ?? $record['DOCROOT'] ?? null, 2048),
            'started_on' => self::date($record['DATE'] ?? null),
            'notes' => implode("\n", $notes),
        ];
    }

    public static function siteKey(?string $url): ?string
    {
        if (! is_string($url) || $url === '') {
            return null;
        }
        $parts = parse_url($url);
        if (! $parts || ! in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])
            || ! in_array($parts['path'] ?? '', ['', '/'], true)) {
            return null;
        }
        $host = DomainName::normalize($parts['host'] ?? '');
        if ($host === null) {
            return null;
        }

        $scheme = strtolower($parts['scheme']);
        $port = $parts['port'] ?? null;
        $default = $port === null || ($scheme === 'https' && $port === 443) || ($scheme === 'http' && $port === 80);

        return $host.($default ? '' : ':'.$port);
    }

    private static function text(mixed $value, int $limit): ?string
    {
        if (! is_string($value) && ! is_numeric($value)) {
            return null;
        }
        $value = trim((string) $value);
        if ($value === '' || preg_match('/[\x00-\x1f\x7f]/', $value)) {
            return null;
        }

        return mb_substr($value, 0, $limit);
    }

    private static function date(mixed $value): ?string
    {
        if (! is_string($value) || ! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $value, $parts)) {
            return null;
        }

        return checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]) ? $value : null;
    }
}
