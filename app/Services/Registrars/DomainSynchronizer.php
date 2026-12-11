<?php

namespace App\Services\Registrars;

use App\Models\Domain;
use App\Models\RegistrarAccount;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Contracts\Encryption\DecryptException;

final class DomainSynchronizer
{
    public function test(User $owner, int $accountId): void
    {
        $account = $this->account($owner, $accountId);
        $this->driver($account)->test($this->credentials($account));
    }

    /** @return array{created:int, updated:int, skipped:int} */
    public function import(User $owner, int $accountId): array
    {
        Gate::forUser($owner)->authorize('create', Domain::class);
        $account = $this->account($owner, $accountId);
        // Network requests happen outside the transaction; no local changes on API failure.
        $rows = $this->driver($account)->domains($this->credentials($account));
        return DB::transaction(function () use ($owner, $account, $rows): array {
            User::query()->whereKey($owner->id)->lockForUpdate()->firstOrFail();
            $account = $this->recheck($owner, $account);
            $counts = ['created' => 0, 'updated' => 0, 'skipped' => 0];
            $seen = [];
            foreach ($rows as $snapshot) {
                if ($snapshot === null || isset($seen[$snapshot->name])) {
                    $counts['skipped']++;
                    continue;
                }
                $seen[$snapshot->name] = true;
                $domain = Domain::query()->ownedBy($owner)->where('name', $snapshot->name)->lockForUpdate()->first();
                if ($domain !== null && ! $this->matches($domain, $account)) {
                    $counts['skipped']++;
                    continue;
                }
                $new = $domain === null;
                $domain ??= $owner->domains()->make(['name' => $snapshot->name, 'domain_registrar_id' => $account->domain_registrar_id]);
                $this->apply($domain, $account, $snapshot);
                $counts[$new ? 'created' : 'updated']++;
            }
            return $counts;
        }, 3);
    }

    public function refresh(User $owner, int $domainId, int $accountId): void
    {
        $domain = Domain::query()->ownedBy($owner)->findOrFail($domainId);
        Gate::forUser($owner)->authorize('update', $domain);
        $account = $this->account($owner, $accountId);
        if (! $this->matches($domain, $account)) {
            throw new RegistrarApiException('Выберите подключение этого регистратора, уже связанное с доменом (или свободный домен без подключения).');
        }
        $snapshot = $this->driver($account)->domain($this->credentials($account), $domain->name, $domain->external_service_id);
        DB::transaction(function () use ($owner, $domain, $account, $snapshot): void {
            User::query()->whereKey($owner->id)->lockForUpdate()->firstOrFail();
            $account = $this->recheck($owner, $account);
            $current = Domain::query()->ownedBy($owner)->lockForUpdate()->findOrFail($domain->id);
            if ($current->name !== $snapshot->name || ! $this->matches($current, $account)) {
                throw new RegistrarApiException('Домен был изменён во время запроса. Повторите обновление.');
            }
            $this->apply($current, $account, $snapshot);
        }, 3);
    }

    public function detach(User $owner, int $domainId): void
    {
        DB::transaction(function () use ($owner, $domainId): void {
            User::query()->whereKey($owner->id)->lockForUpdate()->firstOrFail();
            $domain = Domain::query()->ownedBy($owner)->lockForUpdate()->findOrFail($domainId);
            Gate::forUser($owner)->authorize('update', $domain);
            $domain->clearApiData();
            $domain->save();
        });
    }

    private function account(User $owner, int $id): RegistrarAccount
    {
        $account = RegistrarAccount::query()->ownedBy($owner)->with('registrar')->findOrFail($id);
        Gate::forUser($owner)->authorize('view', $account);
        return $account;
    }

    private function recheck(User $owner, RegistrarAccount $previous): RegistrarAccount
    {
        $current = RegistrarAccount::query()->ownedBy($owner)->with('registrar')->lockForUpdate()->findOrFail($previous->id);
        if ($current->domain_registrar_id !== $previous->domain_registrar_id || $current->getRawOriginal('credentials') !== $previous->getRawOriginal('credentials') || $current->registrar->api_driver !== $previous->registrar->api_driver) {
            throw new RegistrarApiException('Настройки подключения изменились. Повторите запрос.');
        }
        return $current;
    }

    private function credentials(RegistrarAccount $account): array
    {
        try {
            return $account->credentials ?? [];
        } catch (DecryptException) {
            throw new RegistrarApiException('Не удалось расшифровать доступы. Проверьте исходный APP_KEY.');
        }
    }

    private function driver(RegistrarAccount $account): RegistrarDriver
    {
        return RegistrarDrivers::get($account->registrar->api_driver);
    }

    private function matches(Domain $domain, RegistrarAccount $account): bool
    {
        return (int) $domain->domain_registrar_id === (int) $account->domain_registrar_id
            && ($domain->registrar_account_id === null || (int) $domain->registrar_account_id === (int) $account->id);
    }

    private function apply(Domain $domain, RegistrarAccount $account, DomainSnapshot $snapshot): void
    {
        $domain->forceFill(array_intersect_key($snapshot->attributes, array_flip(Domain::API_FIELDS)));
        $domain->forceFill(['registrar_account_id' => $account->id, 'api_synced_at' => now()])->save();
    }
}
