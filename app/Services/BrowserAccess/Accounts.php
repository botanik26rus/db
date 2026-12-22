<?php
namespace App\Services\BrowserAccess;
use App\Models\{User,EmailAccount,EmailDomain,WebsiteAccount,VkAccount,OkAccount};
use Illuminate\Support\Facades\Gate;
final class Accounts
{
    // Deliberately exact HTTPS origin, including port. No suffix or wildcard match.
    public static function origin(?string $url): ?string
    {
        if (!$url || strlen($url)>2048 || preg_match('/[\\\\\x00-\x20\x7f]/', $url)) return null;
        $parts = parse_url($url);
        if (!$parts || strtolower($parts['scheme']??'') !== 'https' || isset($parts['user']) || isset($parts['pass'])) return null;
        $host = strtolower($parts['host']??'');
        if (str_starts_with($host,'[') && str_ends_with($host,']')) {
            $ip = filter_var(substr($host,1,-1),FILTER_VALIDATE_IP,FILTER_FLAG_IPV6);
            if (!$ip) return null;
            $host = '['.inet_ntop(inet_pton($ip)).']';
        } elseif (!filter_var($host,FILTER_VALIDATE_IP,FILTER_FLAG_IPV4)) {
            // Reject ambiguous numeric hosts, unicode and trailing dots; enter IDN in punycode.
            if (!preg_match('/^(?=.{1,253}$)(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)*[a-z](?:[a-z0-9-]{0,61}[a-z0-9])?$/D',$host)) return null;
        }
        $port = $parts['port']??443;
        if ($port<1 || $port>65535) return null;
        return 'https://'.$host.($port===443?'':':'.$port);
    }

    // Legacy backup validation uses origin() above. Current discovery accepts both schemes.
    public static function siteOrigin(?string $url): ?string
    {
        if (!$url || !preg_match('~^https?://~i',$url)) return null;
        $parts=parse_url($url);
        if (!$parts || isset($parts['user']) || isset($parts['pass'])) return null;
        $scheme=strtolower($parts['scheme']);
        $host=EmailDomain::normalizeHost($parts['host']??null);
        if (!$host) return null;
        $port=$parts['port']??($scheme==='https'?443:80);
        if($port<1 || $port>65535) return null;
        return $scheme.'://'.$host.($port===($scheme==='https'?443:80)?'':':'.$port);
    }

    private static function configuredOrigin(?string $url): ?string
    {
        $url=trim((string)$url);
        if ($url==='') return null;
        if (!str_contains($url,'://')) $url='https://'.$url;
        return self::siteOrigin($url);
    }

    private function origins(string $host): array
    {
        return array_values(array_filter([self::siteOrigin('https://'.$host),self::siteOrigin('http://'.$host)]));
    }
    private function query(User $user, string $source)
    {
        return match ($source) {
            'email' => EmailAccount::query()->ownedBy($user)
                ->whereHas('emailDomain',fn($q)=>$q->ownedBy($user)->whereNotNull('webmail_host'))
                ->with(['emailDomain'=>fn($q)=>$q->ownedBy($user)]),
            'website' => WebsiteAccount::query()->ownedBy($user)
                ->whereHas('website',fn($q)=>$q->ownedBy($user))
                ->with(['website'=>fn($q)=>$q->ownedBy($user),'emailAccount'=>fn($q)=>$q->ownedBy($user)]),
            'vk' => VkAccount::query()->ownedBy($user),
            'ok' => OkAccount::query()->ownedBy($user),
        };
    }
    private const SOURCES = ['email','website','vk','ok'];

    private function describe($record, string $source): ?array
    {
        $field=in_array($source,['vk','ok'],true)?'pass':'password';
        // Discovery must not silently discard records because a secret cannot be decrypted.
        $stored=$record->getRawOriginal($field);
        if (!is_string($stored) || trim($stored)==='') return null;
        $login=trim((string)$record->login); $email='';
        if ($source==='email') {
            $domain=$record->emailDomain;
            if (!$domain || !$domain->webmail_host || EmailDomain::fromAddress($login)!==EmailDomain::normalizeHost($domain->name)) return null;
            $email=$login; $login=explode('@',$login,2)[0];
            $origins=$this->origins($domain->webmail_host);
        } elseif ($source==='website') {
            if (!$record->website) return null;
            $email=trim((string)$record->emailAccount?->login);
            $origins=array_values(array_unique(array_filter(array_map([self::class,'configuredOrigin'],[$record->website->url,$record->website->admin_url,$record->login_url]))));
        } else {
            if ($source==='vk') $email=trim((string)$record->email);
            $origins=$source==='vk'?['https://vk.com','https://m.vk.com','https://id.vk.com','https://vk.ru','https://m.vk.ru','https://id.vk.ru']:['https://ok.ru','https://m.ok.ru'];
        }
        if (!$email && filter_var($login,FILTER_VALIDATE_EMAIL)) $email=$login;
        if (!$login) $login=$email;
        if (!$login || !$origins) return null;
        $labels=['email'=>'Электронная почта','website'=>'Сайт','vk'=>'ВКонтакте','ok'=>'Одноклассники'];
        return ['source'=>$source,'source_label'=>$labels[$source],'id'=>$record->id,'label'=>$source==='email'?$email:$login,'login'=>$login,'email'=>$email,'origins'=>$origins];
    }
    private function rows(User $user): iterable
    {
        foreach(self::SOURCES as $source) foreach($this->query($user,$source)->lazyById(200) as $record) {
            if (Gate::forUser($user)->allows('view',$record) && ($row=$this->describe($record,$source))) yield $row;
        }
    }
    public function counts(User $user): array
    {
        $counts=[];
        foreach($this->rows($user) as $row) foreach($row['origins'] as $origin) $counts[$origin]=($counts[$origin]??0)+1;
        return $counts;
    }
    public function matches(User $user,string $origin): array
    {
        $rows=[];
        foreach($this->rows($user) as $row) if(in_array($origin,$row['origins'],true)) { unset($row['origins']); $rows[]=$row; }
        return $rows;
    }
    public function reveal(User $user,string $source,int $id,string $origin): array
    {
        abort_unless(in_array($source,self::SOURCES,true),404);
        abort_unless(str_starts_with($origin,'https://'),403,'Пароль нельзя передавать на HTTP-страницу.');
        $record=$this->query($user,$source)->findOrFail($id);
        Gate::forUser($user)->authorize('view',$record);
        $row=$this->describe($record,$source);
        abort_unless($row && in_array($origin,$row['origins'],true),404);
        $field=in_array($source,['vk','ok'],true)?'pass':'password';
        try { $secret=$record->$field; }
        catch (\Illuminate\Contracts\Encryption\DecryptException) { abort(409,'Не удалось расшифровать пароль. Сохраните пароль заново в панели.'); }
        abort_unless(is_string($secret) && $secret!=='',404);
        return ['login'=>$row['login'],'email'=>$row['email'],'password'=>$secret];
    }
}
