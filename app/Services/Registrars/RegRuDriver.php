<?php

namespace App\Services\Registrars;

use App\Support\DomainName;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

final class RegRuDriver implements RegistrarDriver
{
    public function endpoint(): string { return 'https://api.reg.ru/api/regru2'; }

    public function credentialFields(): array
    {
        return ['username' => ['label' => 'Логин REG.RU', 'secret' => false], 'password' => ['label' => 'Пароль API', 'secret' => true]];
    }

    public function test(#[\SensitiveParameter] array $credentials): void
    {
        $this->request('nop', $credentials);
    }

    public function domains(#[\SensitiveParameter] array $credentials): array
    {
        $rows = $this->services($this->request('service/get_list', $credentials, ['servtype' => 'domain']), 'service/get_list');
        $snapshots = array_map(fn ($row) => $this->snapshot($row), $rows);
        $rejected = array_filter($snapshots, fn ($snapshot) => $snapshot === null);
        $reasons = [];
        foreach ($rejected as $index => $unused) {
            $row = $rows[$index];
            $reason = match (true) {
                ! is_array($row) => 'not_an_object',
                ! empty($row['error_code']) => 'service_error:'.($this->safeCode($row['error_code'], $credentials) ?? 'unknown'),
                isset($row['result']) && $row['result'] !== 'success' => 'service_result_not_success',
                ($row['servtype'] ?? 'domain') !== 'domain' => 'not_domain',
                ! is_string($row['dname'] ?? $row['domain_name'] ?? null) => 'missing_domain_name',
                DomainName::normalize($row['dname'] ?? $row['domain_name']) === null => 'invalid_domain_name',
                default => 'invalid_or_missing_service_id',
            };
            $reasons[$reason] = ($reasons[$reason] ?? 0) + 1;
        }
        Log::channel('registrar_api')->info('regru.list.parsed', [
            'received' => count($rows), 'accepted' => count($rows) - count($rejected),
            'rejected' => count($rejected), 'reasons' => $reasons,
        ]);
        return $snapshots;
    }

    public function domain(#[\SensitiveParameter] array $credentials, string $name, ?string $externalId): DomainSnapshot
    {
        // service_id is preferred by REG.RU. Verify the returned name before accepting the result.
        $params = $externalId !== null ? ['service_id' => $externalId] : ['domain_name' => $name, 'servtype' => 'domain'];
        $rows = $this->services($this->request('service/get_info', $credentials, $params), 'service/get_info');
        foreach ($rows as $row) {
            $snapshot = $this->snapshot($row);
            if ($snapshot !== null && $snapshot->name === $name) {
                return $snapshot;
            }
        }
        Log::channel('registrar_api')->warning('regru.domain.not_matched', ['rows' => count($rows), 'used_service_id' => $externalId !== null]);
        throw new RegistrarApiException('Домен не найден в выбранном аккаунте либо API вернул ошибку по услуге.');
    }

    /** Read delegation and zone; the registrar may not manage the actual DNS zone. */
    public function dns(#[\SensitiveParameter] array $credentials, string $name): array
    {
        $row = $this->dnsRow($this->request('domain/get_nss', $credentials, ['domain_name'=>$name]), $name);
        $raw = $row['nss'] ?? $row['nameservers'] ?? $row;
        $servers = [];
        if (! is_array($raw)) throw new RegistrarApiException('Неожиданный формат NS REG.RU.');
        foreach ($raw as $key=>$value) {
            if ($raw === $row && ! preg_match('/^ns[0-9]+$/', (string)$key)) continue;
            if ($raw !== $row && ! is_int($key) && ! preg_match('/^ns[0-9]+$/', (string)$key)) continue;
            $value = is_array($value) ? ($value['name'] ?? $value['ns'] ?? $value['hostname'] ?? null) : $value;
            if (is_string($value) && ($server = DomainName::normalize(rtrim($value,'.'))) !== null) $servers[] = $server;
        }
        $servers = array_values(array_unique($servers));
        if (! $servers && $raw !== [] && ! (isset($raw['ns0']) && $raw['ns0'] === '')) throw new RegistrarApiException('REG.RU не вернул ожидаемые NS.');
        $result = ['dns_nameservers'=>implode("\n",$servers),'dns_zone_status'=>'zone_unavailable','dns_checked_at'=>now()];
        try {
            $zone = $this->dnsRow($this->request('zone/get_resource_records',$credentials,['domain_name'=>$name]),$name);
            if (! is_array($zone['rrs'] ?? null) || ! array_is_list($zone['rrs'])) throw new RegistrarApiException('Неожиданный формат зоны.');
            $records = [];
            foreach ($zone['rrs'] as $rr) {
                if (! is_array($rr) || ! is_string($rr['rectype'] ?? null) || ! is_string($rr['content'] ?? null) || ! is_string($rr['subname'] ?? null)) throw new RegistrarApiException('Неожиданный формат DNS-записи.');
                $records[] = array_intersect_key($rr,array_flip(['rectype','subname','content','prio','ttl','state']));
            }
            $encoded = json_encode($records,JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
            if (strlen($encoded)>60000) throw new RegistrarApiException('Зона слишком велика для локального снимка.');
            $result['dns_records']=$encoded;
            $result['dns_zone_status']='available';
        } catch (RegistrarApiException) { /* NS remain useful; never claim an empty external zone. */ }
        return $result;
    }

    private function dnsRow(array $body, string $name): array
    {
        $rows = $body['answer']['domains'] ?? null;
        if (is_array($rows)) foreach ($rows as $row) {
            if (is_array($row) && DomainName::normalize((string)($row['dname'] ?? $row['domain_name'] ?? '')) === $name
                && empty($row['error_code']) && ($row['result'] ?? 'success') === 'success') return $row;
        }
        throw new RegistrarApiException('REG.RU не вернул DNS для выбранного домена.');
    }

    private function request(string $method, #[\SensitiveParameter] array $credentials, array $params = []): array
    {
        $context = ['request_id' => (string) Str::uuid(), 'method' => $method];
        $log = Log::channel('registrar_api');
        foreach (['username', 'password'] as $key) {
            if (! is_string($credentials[$key] ?? null) || trim($credentials[$key]) === '') {
                $log->warning('regru.request.missing_credentials', $context + ['field' => $key]);
                throw new RegistrarApiException('Заполните логин и пароль API.');
            }
        }
        $log->info('regru.request.started', $context);
        $started = microtime(true);
        try {
            $response = Http::asForm()->acceptJson()->connectTimeout(5)->timeout(25)
                ->withOptions(['allow_redirects' => false])
                ->post($this->endpoint().'/'.$method, array_merge($params, [
                    'username' => $credentials['username'], 'password' => $credentials['password'],
                    'output_format' => 'json', 'lang' => 'ru',
                ]));
        } catch (ConnectionException $e) {
            // Extract only cURL's numeric error, not the exception message/URL.
            preg_match('/cURL error (\d{1,3})\b/i', $e->getMessage(), $match);
            $log->warning('regru.request.connection_failed', $context + [
                'curl_errno' => isset($match[1]) ? (int) $match[1] : null,
                'duration_ms' => (int) round((microtime(true) - $started) * 1000),
            ]);
            throw new RegistrarApiException('Не удалось соединиться с REG.RU. Проверьте сеть и повторите позже.');
        }
        $body = $response->json();
        $result = is_array($body) ? ($body['result'] ?? null) : null;
        $answer = is_array($body) ? ($body['answer'] ?? null) : null;
        $services = is_array($answer) ? ($answer['services'] ?? null) : null;
        $diagnostics = $context + [
            'http_status' => $response->status(),
            'duration_ms' => (int) round((microtime(true) - $started) * 1000),
            'response_bytes' => strlen($response->body()),
            'json_type' => get_debug_type($body),
            'result' => in_array($result, ['success', 'error'], true) ? $result : 'missing_or_unknown',
            'error_code' => $this->safeCode(is_array($body) ? ($body['error_code'] ?? null) : null, $credentials),
            'has_error_text' => is_array($body) && isset($body['error_text']),
            'answer_type' => get_debug_type($answer),
            'services_type' => get_debug_type($services),
            'services_count' => is_array($services) ? count($services) : null,
            'services_is_list' => is_array($services) && array_is_list($services),
        ];
        if (! $response->successful() || $result !== 'success') {
            $log->warning('regru.response.failed', $diagnostics);
        } else {
            $log->info('regru.response.received', $diagnostics);
        }
        if (! $response->successful()) {
            throw new RegistrarApiException('REG.RU вернул HTTP '.$response->status().'.');
        }
        if (! is_array($body) || ($body['result'] ?? null) !== 'success') {
            $message = match (is_array($body) ? ($body['error_code'] ?? null) : null) {
                'PASSWORD_AUTH_FAILED', 'NO_AUTH', 'NO_USERNAME' => 'REG.RU не принял логин или пароль API.',
                'ACCESS_DENIED', 'IP_ACCESS_DENIED', 'RESELLER_AUTH_FAILED' => 'REG.RU запретил API-доступ. Проверьте ограничения IP и права аккаунта.',
                'SERVICE_NOT_FOUND', 'DOMAIN_NOT_FOUND', 'SERVICE_ID_NOT_FOUND' => 'Домен не найден в выбранном аккаунте.',
                'IP_EXCEEDED_ALLOWED_CONNECTION_RATE', 'ACCOUNT_EXCEEDED_ALLOWED_CONNECTION_RATE' => 'Превышен лимит запросов REG.RU. Повторите позже.',
                default => 'REG.RU вернул ошибку или неожиданный формат ответа. Проверьте настройки доступа и повторите позже.',
            };
            throw new RegistrarApiException($message);
        }
        return $body;
    }

    private function safeCode(mixed $code, #[\SensitiveParameter] array $credentials): ?string
    {
        if (! is_string($code) || ! preg_match('/\A[A-Z][A-Z0-9_]{0,79}\z/', $code)) {
            return null;
        }
        foreach ($credentials as $secret) {
            if (is_string($secret) && $secret !== '' && stripos($code, $secret) !== false) {
                return null;
            }
        }
        return $code;
    }

    private function services(array $body, string $method): array
    {
        $rows = $body['answer']['services'] ?? null;
        if (! is_array($rows) || ! array_is_list($rows)) {
            Log::channel('registrar_api')->warning('regru.response.unexpected_services', ['method' => $method, 'services_type' => get_debug_type($rows)]);
            throw new RegistrarApiException('REG.RU не вернул ожидаемый список услуг. Локальные записи не изменены.');
        }
        return $rows;
    }

    private function snapshot(mixed $row): ?DomainSnapshot
    {
        if (! is_array($row) || ! empty($row['error_code']) || (isset($row['result']) && $row['result'] !== 'success') || ($row['servtype'] ?? 'domain') !== 'domain') {
            return null;
        }
        $name = $row['dname'] ?? $row['domain_name'] ?? null;
        if (! is_string($name) || ($name = DomainName::normalize($name)) === null) {
            return null;
        }
        $id = $row['service_id'] ?? null;
        if ((! is_string($id) && ! is_int($id)) || ! preg_match('/\A[0-9]{1,100}\z/', (string) $id)) {
            return null;
        }
        $attributes = ['external_service_id' => (string) $id];
        foreach (['state' => 'external_state', 'servtype' => 'external_service_type', 'subtype' => 'external_subtype', 'uplink_service_id' => 'external_uplink_id'] as $remote => $local) {
            if (array_key_exists($remote, $row)) {
                $value = $row[$remote];
                $limit = $remote === 'state' ? 50 : 100;
                if ($value === null || $value === '') {
                    $attributes[$local] = null;
                } elseif ((is_string($value) || is_int($value)) && strlen((string) $value) <= $limit) {
                    $attributes[$local] = (string) $value;
                }
            }
        }
        foreach (['creation_date' => 'registered_on', 'expiration_date' => 'expires_on'] as $remote => $local) {
            if (! array_key_exists($remote, $row)) { continue; }
            $value = $row[$remote];
            if ($value === null || $value === '' || $value === '0000-00-00') {
                $attributes[$local] = null;
            } elseif (is_string($value) && preg_match('/\A(\d{4})-(\d{2})-(\d{2})\z/', $value, $parts) && checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
                $attributes[$local] = $value;
            }
        }
        return new DomainSnapshot($name, $attributes);
    }
}
