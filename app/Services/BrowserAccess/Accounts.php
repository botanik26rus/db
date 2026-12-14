<?php

namespace App\Services\BrowserAccess;

use App\Models\{User, WebsiteAccount, WebsiteDatabase, EmailAccount, RegistrarAccount, VpsHoster, VpsServerAccount, VkAccount, PhoneNumber};
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;

final class Accounts
{
    public const SOURCES = [
        'website'=>[WebsiteAccount::class, 'Сайты', ['website','emailAccount']],
        'registrar'=>[RegistrarAccount::class, 'Регистраторы доменов', ['registrar']],
        'hoster'=>[VpsHoster::class, 'Хостеры', ['emailAccount']],
        'server'=>[VpsServerAccount::class, 'VPS-серверы', ['server']],
        'email'=>[EmailAccount::class, 'Электронная почта', []],
        'vk'=>[VkAccount::class, 'ВКонтакте', []],
        'phone'=>[PhoneNumber::class, 'Личные кабинеты операторов', []],
        'database'=>[WebsiteDatabase::class, 'Веб-интерфейсы баз данных', ['website']],
    ];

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

    private function query(User $user, string $source)
    {
        [$model, , $relations] = self::SOURCES[$source] ?? abort(404);
        $query = $model::query()->ownedBy($user);
        foreach ($relations as $relation) {
            $query->with([$relation=>fn ($q) => $relation === 'registrar' ? $q : $q->where('user_id',$user->id)]);
        }
        return $query;
    }

    public function record(User $user, string $source, int $id): Model
    {
        return $this->query($user,$source)->findOrFail($id);
    }

    private function secretField(string $source): string
    {
        return match($source) { 'vk'=>'pass', 'registrar'=>'browser_password', default=>'password' };
    }

    public function describe(string $source, Model $r): array
    {
        $login = match($source) {'registrar'=>$r->browser_login, 'phone'=>$r->number, default=>$r->login};
        $email = match($source) {'website','hoster'=>$r->emailAccount?->login,'vk'=>$r->email,'email'=>$r->login,default=>null};
        $login = (string) ($login ?: $email ?: '');
        $email = filter_var($email,FILTER_VALIDATE_EMAIL) ? (string)$email : (filter_var($login,FILTER_VALIDATE_EMAIL) ? $login : null);
        $suggested = match($source) {
            'website'=>$r->login_url ?: ($r->website?->admin_url ?: $r->website?->url),
            'hoster'=>$r->website,
            'database'=>$r->admin_url,
            'phone'=>$r->cabinet_url,
            'vk'=>'https://vk.com',
            default=>null,
        };
        $label = match($source) {
            'website'=>$r->website?->name, 'registrar'=>trim(($r->registrar?->name??'').' — '.$r->label),
            'hoster'=>$r->name,'server'=>$r->server?->name,'vk'=>$r->username,'phone'=>$r->operator,
            'database'=>$r->name,default=>$login,
        };
        $origin = self::origin($r->browser_url ?? $suggested);
        $enabled = (bool)$r->browser_enabled;
        $hasSecret = (string)$r->getRawOriginal($this->secretField($source)) !== '';
        return ['source'=>$source,'source_label'=>self::SOURCES[$source][1],'id'=>$r->id,'label'=>(string)($label?:$login?:('#'.$r->id)),
            'login'=>$login,'email'=>$email,'enabled'=>$enabled,'origin'=>$origin,'url'=>$r->browser_url,'suggested'=>$suggested,
            'has_secret'=>$hasSecret,'ready'=>$enabled && $origin !== null && $login !== '' && $hasSecret];
    }

    public function rows(User $user): iterable
    {
        foreach (self::SOURCES as $source=>$_) {
            foreach ($this->query($user,$source)->orderBy('id')->lazy(200) as $record) yield $this->describe($source,$record);
        }
    }

    public function counts(User $user): array
    {
        $counts=[];
        foreach ($this->rows($user) as $row) if ($row['ready']) $counts[$row['origin']]=($counts[$row['origin']]??0)+1;
        return $counts;
    }

    public function matches(User $user, string $origin): array
    {
        $rows=[];
        foreach ($this->rows($user) as $row) if ($row['ready'] && $row['origin']===$origin) {
            $rows[]=array_intersect_key($row,array_flip(['source','source_label','id','label','login','email']));
        }
        return $rows;
    }

    public function reveal(User $user, string $source, int $id, string $origin): array
    {
        $record=$this->record($user,$source,$id);
        Gate::forUser($user)->authorize('view',$record);
        $row=$this->describe($source,$record);
        abort_unless($row['ready'] && $row['origin']===$origin,404);
        // Never decrypt on list or count. Only the selected, owner-scoped record.
        try { $secret=$record->getAttribute($this->secretField($source)); }
        catch (\Illuminate\Contracts\Encryption\DecryptException) { abort(409,'Не удалось расшифровать пароль.'); }
        abort_unless(is_string($secret) && $secret!=='',404);
        return ['login'=>$row['login'],'email'=>$row['email'],'password'=>$secret];
    }

    public function setSource(User $user, string $source, bool $enabled): void
    {
        $this->query($user,$source)->update(['browser_enabled'=>$enabled]);
    }
}
