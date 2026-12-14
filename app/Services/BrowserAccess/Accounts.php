<?php
namespace App\Services\BrowserAccess;
use App\Models\{User,EmailAccount,EmailDomain};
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

    private function origins(string $host): array
    {
        return array_values(array_filter([self::siteOrigin('https://'.$host),self::siteOrigin('http://'.$host)]));
    }
    private function query(User $user)
    {
        return EmailAccount::query()->ownedBy($user)
            ->whereHas('emailDomain',fn($q)=>$q->ownedBy($user)->whereNotNull('webmail_host'))
            ->with(['emailDomain'=>fn($q)=>$q->ownedBy($user)]);
    }
    private function describe(EmailAccount $record): ?array
    {
        $domain=$record->emailDomain;
        if (!$domain || !$domain->webmail_host || EmailDomain::fromAddress($record->login)!==$domain->name || !filled($record->getRawOriginal('password'))) return null;
        return ['source'=>'email','source_label'=>'Электронная почта','id'=>$record->id,'label'=>$record->login,'login'=>explode('@',$record->login,2)[0],'email'=>$record->login];
    }
    public function counts(User $user): array
    {
        $counts=[];
        foreach ($this->query($user)->lazyById(200) as $record) if ($this->describe($record)) {
            foreach($this->origins($record->emailDomain->webmail_host) as $origin) $counts[$origin]=($counts[$origin]??0)+1;
        }
        return $counts;
    }
    public function matches(User $user,string $origin): array
    {
        $rows=[];
        foreach ($this->query($user)->lazyById(200) as $record) if (in_array($origin,$this->origins($record->emailDomain->webmail_host ?? ''),true) && ($row=$this->describe($record))) $rows[]=$row;
        return $rows;
    }
    public function reveal(User $user,string $source,int $id,string $origin): array
    {
        abort_unless($source==='email',404);
        abort_unless(str_starts_with($origin,'https://'),403,'Пароль нельзя передавать на HTTP-страницу.');
        $record=$this->query($user)->findOrFail($id);
        Gate::forUser($user)->authorize('view',$record);
        $row=$this->describe($record);
        abort_unless($row && in_array($origin,$this->origins($record->emailDomain->webmail_host),true),404);
        try { $secret=$record->password; }
        catch (\Illuminate\Contracts\Encryption\DecryptException) { abort(409,'Не удалось расшифровать пароль.'); }
        abort_unless(is_string($secret) && $secret!=='',404);
        return ['login'=>$row['login'],'email'=>$row['email'],'password'=>$secret];
    }
}
