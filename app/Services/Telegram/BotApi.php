<?php

namespace App\Services\Telegram;

use App\Models\{TelegramBot, User};
use GuzzleHttp\Client;
use GuzzleHttp\ClientInterface;
use Illuminate\Support\Facades\DB;
use Throwable;

/** Only read-only Telegram API methods; raw URLs, responses and exceptions are never logged. */
final class BotApi
{
    private ClientInterface $client;

    public function __construct(?ClientInterface $client = null)
    {
        $this->client = $client ?? new Client();
    }

    public function refresh(int $ownerId, int $botId): string
    {
        $query = fn () => TelegramBot::query()->ownedBy($ownerId)
            ->whereHas('account', fn ($query) => $query->ownedBy($ownerId));
        $bot = $query()->findOrFail($botId);
        $raw = $bot->getRawOriginal('bot_token');
        $profile = [];
        try {
            $token = $bot->bot_token;
            $status = 'missing';
            if (TelegramBot::validToken($token)) {
                [$status, $me] = $this->request($token, 'getMe');
                if ($status === 'valid') {
                    if (($me['is_bot'] ?? null) !== true || !is_int($me['id'] ?? null) || $me['id'] <= 0 || $me['id'] > 4503599627370495 ||
                        !is_string($me['first_name'] ?? null) || trim($me['first_name']) === '' || mb_strlen($me['first_name']) > 255 ||
                        !is_string($me['username'] ?? null) || !preg_match('/^[A-Za-z0-9_]{1,64}$/D', $me['username']) ||
                        (string)$me['id'] !== explode(':', $token, 2)[0]) {
                        $status = 'error';
                    } else {
                        $profile = ['bot_id' => (string)$me['id'], 'name' => $me['first_name'], 'username' => $me['username']];
                        foreach (['getMyDescription' => 'description', 'getMyShortDescription' => 'short_description'] as $method => $field) {
                            [$result, $data] = $this->request($token, $method);
                            if ($result === 'valid' && is_string($data[$field] ?? null) && mb_strlen($data[$field]) <= ($field === 'description' ? 512 : 120)) {
                                $profile[$field] = $data[$field];
                            }
                        }
                    }
                }
            } elseif ($token !== null) {
                $status = 'invalid';
            }
        } catch (Throwable) {
            $status = 'error';
        }
        // Network calls are outside the transaction. Never apply a stale response after a token change.
        return DB::transaction(function () use ($query, $ownerId, $botId, $raw, $status, $profile) {
            User::query()->whereKey($ownerId)->lockForUpdate()->firstOrFail();
            $fresh = $query()->lockForUpdate()->findOrFail($botId);
            if ($fresh->getRawOriginal('bot_token') !== $raw) return 'stale';
            if ($status === 'valid' && TelegramBot::query()->ownedBy($ownerId)->where('bot_id', $profile['bot_id'])->whereKeyNot($botId)->exists()) {
                $status = 'duplicate';
            }
            if ($status === 'valid') $fresh->forceFill($profile);
            $fresh->forceFill(['api_status' => $status, 'checked_at' => now()])->save();
            return $status;
        });
    }

    private function request(#[\SensitiveParameter] string $token, string $method): array
    {
        // Telegram requires the token in the HTTPS path. Direct Guzzle avoids Laravel
        // HTTP request events containing this URL; no redirects, retries or debug output.
        try {
            $response = $this->client->request('POST', 'https://api.telegram.org/bot'.$token.'/'.$method, [
                'http_errors' => false, 'allow_redirects' => false, 'connect_timeout' => 3,
                'timeout' => 5, 'verify' => true, 'debug' => false, 'headers' => ['Accept' => 'application/json'],
            ]);
            $code = $response->getStatusCode();
            if (in_array($code, [401, 403, 404], true)) return ['invalid', []];
            if ($code !== 200) return ['error', []];
            $body = $response->getBody()->read(65537);
            if (strlen($body) > 65536) return ['error', []];
            $data = json_decode($body, true, 32, JSON_THROW_ON_ERROR);
            if (($data['ok'] ?? null) !== true || !is_array($data['result'] ?? null)) return ['error', []];
            return ['valid', $data['result']];
        } catch (Throwable) {
            return ['error', []];
        }
    }
}
