<?php

namespace App\Services\Hestia;

use App\Models\{EmailAccount, EmailDomain, HestiaConnection, User};
use Illuminate\Support\Facades\{DB, Gate};

final class HestiaMailImporter
{
    public function import(User $owner, int $connectionId, ?string $onlyUser = null): array
    {
        $gate = Gate::forUser($owner);
        $gate->authorize('create', EmailDomain::class);
        $gate->authorize('create', EmailAccount::class);
        $connection = HestiaConnection::query()->ownedBy($owner)->findOrFail($connectionId);
        $gate->authorize('view', $connection);
        $client = HestiaClient::connect($connection->panel_url, (string) $connection->access_key, (string) $connection->secret_key);
        $users = filled($onlyUser) ? [HestiaClient::user(trim($onlyUser))] : $client->users();
        $rows = []; $total = 0;
        foreach ($users as $user) {
            foreach ($client->mailDomains($user) as $name => $record) {
                if (!is_string($name) || !is_array($record) || EmailDomain::normalizeHost($name) !== $name || isset($rows[$name])) {
                    throw new HestiaException('Некорректный или повторяющийся почтовый домен HestiaCP. Импорт отменён.');
                }
                if (count($rows) >= 10000) throw new HestiaException('Слишком много почтовых доменов.');
                $accounts = [];
                foreach ($client->mailAccounts($user, $name) as $local => $account) {
                    $address = $local.'@'.$name;
                    if (!is_array($account) || strlen($address)>254 || !filter_var($address, FILTER_VALIDATE_EMAIL)) throw new HestiaException('Некорректный адрес почтового ящика HestiaCP.');
                    if (++$total > 50000) throw new HestiaException('Слишком много почтовых ящиков.');
                    $accounts[$address] = self::status($account);
                }
                $rows[$name] = ['user'=>$user, 'status'=>self::status($record), 'accounts'=>$accounts];
            }
        }
        return DB::transaction(function () use ($owner, $connection, $rows, $gate, $onlyUser) {
            User::query()->whereKey($owner->id)->lockForUpdate()->firstOrFail();
            $counts = ['domains'=>['created'=>0,'updated'=>0,'unchanged'=>0,'missing'=>0], 'accounts'=>['created'=>0,'updated'=>0,'unchanged'=>0,'missing'=>0], 'skipped'=>0];
            $existing = EmailDomain::query()->ownedBy($owner)->get()->keyBy('name');
            foreach ($rows as $name => $row) {
                $domain = $existing->get($name) ?? new EmailDomain(['name'=>$name]);
                if ($domain->hestia_connection_id && (int)$domain->hestia_connection_id !== (int)$connection->id) { ++$counts['skipped']; continue; }
                $domain->user_id = $owner->id;
                $domain->forceFill(['hestia_connection_id'=>$connection->id,'hestia_user'=>$row['user'],'hestia_status'=>$row['status']]);
                $this->persist($domain, $counts['domains'], $gate);
                $accounts = EmailAccount::query()->ownedBy($owner)->where('email_domain_id',$domain->id)->get()->keyBy('login');
                foreach ($row['accounts'] as $address => $status) {
                    $account = EmailAccount::query()->ownedBy($owner)->where('login',$address)->first() ?? new EmailAccount(['login'=>$address,'password'=>'']);
                    $account->user_id = $owner->id;
                    $account->forceFill(['email_domain_id'=>$domain->id,'hestia_status'=>$status]);
                    $this->persist($account, $counts['accounts'], $gate);
                }
                foreach ($accounts as $address => $account) {
                    if (!array_key_exists($address,$row['accounts']) && $account->hestia_status !== null) $this->missing($account,$counts['accounts'],$gate);
                }
            }
            foreach ($existing as $name => $domain) {
                if ((int)$domain->hestia_connection_id !== (int)$connection->id || isset($rows[$name]) || (filled($onlyUser) && $domain->hestia_user !== trim($onlyUser))) continue;
                $this->missing($domain,$counts['domains'],$gate);
                foreach ($domain->accounts()->ownedBy($owner)->whereNotNull('hestia_status')->get() as $account) $this->missing($account,$counts['accounts'],$gate);
            }
            return $counts;
        });
    }

    private static function status(array $row): string
    {
        return match (strtolower((string)($row['SUSPENDED'] ?? ''))) { 'yes'=>'suspended', 'no'=>'active', default=>'unknown' };
    }

    private function persist($record, array &$counts, $gate): void
    {
        $gate->authorize($record->exists ? 'update' : 'create', $record->exists ? $record : $record::class);
        $key = !$record->exists ? 'created' : ($record->isDirty() ? 'updated' : 'unchanged');
        if ($key !== 'unchanged') $record->save();
        ++$counts[$key];
    }

    private function missing($record, array &$counts, $gate): void
    {
        $gate->authorize('update',$record);
        if ($record->hestia_status !== 'missing') { $record->hestia_status = 'missing'; $record->save(); }
        ++$counts['missing'];
    }
}
