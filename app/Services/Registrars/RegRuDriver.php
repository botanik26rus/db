<?php

namespace App\Services\Registrars;

use App\Support\DomainName;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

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
        $rows = $this->services($this->request('service/get_list', $credentials, ['servtype' => 'domain']));
        return array_map(fn ($row) => $this->snapshot($row), $rows);
    }

    public function domain(#[\SensitiveParameter] array $credentials, string $name, ?string $externalId): DomainSnapshot
    {
        // service_id is preferred by REG.RU. Verify the returned name before accepting the result.
        $params = $externalId !== null ? ['service_id' => $externalId] : ['domain_name' => $name, 'servtype' => 'domain'];
        $rows = $this->services($this->request('service/get_info', $credentials, $params));
        foreach ($rows as $row) {
            $snapshot = $this->snapshot($row);
            if ($snapshot !== null && $snapshot->name === $name) {
                return $snapshot;
            }
        }
        throw new RegistrarApiException('Домен не найден в выбранном аккаунте либо API вернул ошибку по услуге.');
    }

    private function request(string $method, #[\SensitiveParameter] array $credentials, array $params = []): array
    {
        foreach (['username', 'password'] as $key) {
            if (! is_string($credentials[$key] ?? null) || trim($credentials[$key]) === '') {
                throw new RegistrarApiException('Заполните логин и пароль API.');
            }
        }
        try {
            $response = Http::asForm()->acceptJson()->connectTimeout(5)->timeout(25)
                ->withOptions(['allow_redirects' => false])
                ->post($this->endpoint().'/'.$method, array_merge($params, [
                    'username' => $credentials['username'], 'password' => $credentials['password'],
                    'output_format' => 'json', 'lang' => 'ru',
                ]));
        } catch (ConnectionException) {
            throw new RegistrarApiException('Не удалось соединиться с REG.RU. Проверьте сеть и повторите позже.');
        }
        if (! $response->successful()) {
            throw new RegistrarApiException('REG.RU вернул HTTP '.$response->status().'.');
        }
        $body = $response->json();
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

    private function services(array $body): array
    {
        $rows = $body['answer']['services'] ?? null;
        if (! is_array($rows) || ! array_is_list($rows)) {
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
