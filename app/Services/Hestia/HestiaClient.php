<?php

namespace App\Services\Hestia;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use JsonException;

final class HestiaClient
{
    public const MAX_RESPONSE_BYTES = 5 * 1024 * 1024;
    public const MAX_USERS = 500;

    private function __construct(
        private string $endpoint,
        #[\SensitiveParameter] private string $accessKey,
        #[\SensitiveParameter] private string $secretKey,
    ) {
    }

    public static function connect(
        string $panelUrl,
        #[\SensitiveParameter] string $accessKey,
        #[\SensitiveParameter] string $secretKey,
    ): self {
        if ($accessKey === '' || strlen($accessKey) > 512 || $secretKey === '' || strlen($secretKey) > 1024) {
            throw new HestiaException('Укажите Access Key и Secret Key HestiaCP.');
        }

        return new self(self::endpoint($panelUrl), $accessKey, $secretKey);
    }

    public static function endpoint(string $url): string
    {
        $url = trim($url);
        if ($url === '' || strlen($url) > 2048 || preg_match('/[\\\\\x00-\x20\x7f]/', $url)) {
            throw new HestiaException('Укажите корректный HTTPS-адрес панели HestiaCP.');
        }

        $parts = parse_url($url);
        if (! $parts || strtolower($parts['scheme'] ?? '') !== 'https'
            || isset($parts['user']) || isset($parts['pass'])
            || isset($parts['query']) || isset($parts['fragment'])) {
            throw new HestiaException('Адрес HestiaCP должен использовать HTTPS, без логина, запроса и фрагмента.');
        }
        if (! in_array($parts['path'] ?? '', ['', '/', '/api', '/api/'], true)) {
            throw new HestiaException('В адресе HestiaCP укажите только сервер или стандартный путь /api/.');
        }

        $sourceHost = $parts['host'] ?? '';
        if (str_starts_with($sourceHost, '[') && str_ends_with($sourceHost, ']')) {
            $ip = filter_var(substr($sourceHost, 1, -1), FILTER_VALIDATE_IP, FILTER_FLAG_IPV6);
            if (! $ip) {
                throw new HestiaException('Некорректный IPv6-адрес панели HestiaCP.');
            }
            $host = '['.inet_ntop(inet_pton($ip)).']';
        } elseif (filter_var($sourceHost, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            $host = $sourceHost;
        } else {
            $host = strtolower($sourceHost);
            if (! preg_match('/^(?=.{1,253}$)(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)*[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?$/D', $host)) {
                throw new HestiaException('Некорректное имя сервера HestiaCP.');
            }
        }

        $port = $parts['port'] ?? 443;
        if ($port < 1 || $port > 65535) {
            throw new HestiaException('Некорректный порт панели HestiaCP.');
        }

        return 'https://'.$host.($port === 443 ? '' : ':'.$port).'/api/';
    }

    public static function user(string $user): string
    {
        if (! preg_match('/^[a-zA-Z0-9](?:[a-zA-Z0-9_.-]{0,63})$/D', $user)) {
            throw new HestiaException('Некорректное имя пользователя HestiaCP.');
        }

        return $user;
    }

    /** @return list<string> */
    public function users(): array
    {
        $data = $this->call('v-list-users', ['json']);
        if (count($data) > self::MAX_USERS) {
            throw new HestiaException('Панель вернула слишком много пользователей для одного импорта.');
        }

        $users = [];
        foreach (array_keys($data) as $user) {
            if (! is_string($user)) {
                throw new HestiaException('HestiaCP вернула неожиданный формат списка пользователей.');
            }
            $users[] = self::user($user);
        }
        sort($users, SORT_STRING);

        return $users;
    }

    public function domains(string $user): array
    {
        return $this->call('v-list-web-domains', [self::user($user), 'json']);
    }

    public function mailDomains(string $user): array
    {
        return $this->call('v-list-mail-domains', [self::user($user), 'json']);
    }

    public function mailAccounts(string $user, string $domain): array
    {
        if (\App\Models\EmailDomain::normalizeHost($domain) !== $domain) throw new HestiaException('Некорректный почтовый домен.');
        return $this->call('v-list-mail-accounts', [self::user($user), $domain, 'json']);
    }

    private function call(string $command, array $arguments): array
    {
        $payload = [
            'hash' => $this->accessKey.':'.$this->secretKey,
            'returncode' => 'no',
            'cmd' => $command,
        ];
        foreach (array_values($arguments) as $index => $argument) {
            $payload['arg'.($index + 1)] = $argument;
        }

        try {
            $response = Http::connectTimeout(5)
                ->timeout(25)
                ->withOptions(['allow_redirects' => false])
                ->asForm()
                ->acceptJson()
                ->post($this->endpoint, $payload);
        } catch (ConnectionException) {
            throw new HestiaException('Не удалось подключиться к HestiaCP. Проверьте HTTPS, порт и доступность API с сервера проекта.');
        }

        $exitCode = $response->header('Hestia-Exit-Code');
        if (! $response->successful() || ($exitCode !== '' && $exitCode !== '0')) {
            $message = match ($response->status()) {
                401, 403 => 'HestiaCP отклонила доступ. Проверьте ключи, профиль команд и разрешённый IP сервера проекта.',
                404 => 'API HestiaCP не найден. Проверьте адрес панели и стандартный путь /api/.',
                default => 'HestiaCP вернула ошибку API. Проверьте разрешения ключа и журнал панели.',
            };
            $safeCode = preg_match('/^[0-9]{1,3}$/D', (string) $exitCode) ? '; код Hestia: '.$exitCode : '';
            throw new HestiaException($message.' (HTTP '.$response->status().$safeCode.')');
        }

        $body = $response->body();
        if (strlen($body) > self::MAX_RESPONSE_BYTES) {
            throw new HestiaException('Ответ HestiaCP превышает допустимый размер 5 МБ.');
        }
        if (preg_match('/^[0-9]{1,3}$/D', trim($body)) && trim($body) !== '0') {
            throw new HestiaException('HestiaCP отклонила команду (код '.trim($body).'). Проверьте профиль API и разрешённый IP.');
        }
        if ($body === '') {
            if (in_array($command, ['v-list-mail-domains','v-list-mail-accounts','v-list-users'], true)) throw new HestiaException('Пустой ответ HestiaCP; импорт отменён.');
            return [];
        }

        try {
            $data = json_decode($body, true, 32, JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING);
        } catch (JsonException) {
            throw new HestiaException('HestiaCP вернула некорректный JSON. Проверьте версию панели и формат API.');
        }
        if (! is_array($data)) {
            throw new HestiaException('HestiaCP вернула неожиданный формат данных.');
        }

        return $data;
    }
}
