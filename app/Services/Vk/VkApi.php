<?php
namespace App\Services\Vk;

use Illuminate\Support\Facades\Http;
use Illuminate\Http\Client\ConnectionException;

final class VkApi
{
    public function call(string $method, #[\SensitiveParameter] string $token, array $params = [], ?string $version = null): array
    {
        $result = $this->request($method, $token, $params, $version);
        if (!is_array($result)) throw new VkApiException('unexpected_response');
        return $result;
    }

    public function permissions(#[\SensitiveParameter] string $token, ?string $version = null): int
    {
        $result = $this->request('account.getAppPermissions', $token, [], $version);
        if (!is_int($result) || $result < 0) throw new VkApiException('unexpected_permissions');
        return $result;
    }

    public function acceptFriend(#[\SensitiveParameter] string $token, int $userId, ?string $version = null): void
    {
        $result = $this->request('friends.add', $token, ['user_id'=>$userId], $version);
        // 2 = accepted; 1/4 = sent/resent, not an accepted incoming request.
        if ($result !== 2) throw new VkApiException('friend_not_approved');
    }

    private function request(string $method, #[\SensitiveParameter] string $token, array $params, ?string $version): mixed
    {
        try {
            $response = Http::asForm()->acceptJson()->connectTimeout(4)->timeout(10)
                ->withOptions(['allow_redirects' => false])
                ->post('https://api.vk.com/method/'.$method, $params + ['access_token'=>$token,'v'=>$version ?? config('vk_monitor.api_version')]);
        } catch (ConnectionException) {
            throw new VkApiException('network');
        }
        if (! $response->successful()) throw new VkApiException('http_'.$response->status());
        $body = $response->json();
        if (isset($body['error'])) {
            $code = (int) ($body['error']['error_code'] ?? 0);
            throw new VkApiException('vk_'.$code, $code);
        }
        if (!is_array($body) || !array_key_exists('response', $body)) throw new VkApiException('unexpected_response');
        return $body['response'];
    }
    public function profile(#[\SensitiveParameter] string $token, bool $stats = true, ?string $version = null): array
    {
        // No user_ids: verify that this is a user token for the account itself.
        $result = $this->call('users.get', $token, ['fields'=>$stats ? 'screen_name,photo_200,online,last_seen,followers_count,counters' : 'screen_name'], $version);
        $profile = $result[0] ?? null;
        if (! is_array($profile) || ! isset($profile['id']) || ! ctype_digit((string)$profile['id'])) throw new VkApiException('unexpected_profile');
        return $profile;
    }
    public function matches(string $vkid, array $profile): bool
    {
        $id = strtolower(trim($vkid));
        return $id === (string)$profile['id'] || $id === 'id'.$profile['id'] || ($id !== '' && $id === strtolower((string)($profile['screen_name'] ?? '')));
    }
}
