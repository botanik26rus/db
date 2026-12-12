<?php

namespace App\Services\Registrars;

use App\Models\Domain;
use App\Models\RegistrarAccount;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Throwable;
use Illuminate\Contracts\Encryption\DecryptException;

final class DomainSynchronizer
{
    public function test(User $owner, int $accountId): void
    {
        $this->diagnose('test', $owner, $accountId, function () use ($owner, $accountId): void {
            $account = $this->account($owner, $accountId);
            $this->driver($account)->test($this->credentials($account));
        });
    }

    /** @return array{created:int, updated:int, skipped:int} */
    public function import(User $owner, int $accountId): array
    {
        return $this->diagnose('import', $owner, $accountId, fn () => $this->performImport($owner, $accountId));
    }

    private function performImport(User $owner, int $accountId): array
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
            $skipReasons = ['invalid_api_row' => 0, 'duplicate_response' => 0, 'different_registrar_or_account' => 0];
            foreach ($rows as $snapshot) {
                if ($snapshot === null || isset($seen[$snapshot->name])) {
                    $counts['skipped']++;
                    $skipReasons[$snapshot === null ? 'invalid_api_row' : 'duplicate_response']++;
                    continue;
                }
                $seen[$snapshot->name] = true;
                $domain = Domain::query()->ownedBy($owner)->where('name', $snapshot->name)->lockForUpdate()->first();
                if ($domain !== null && ! $this->matches($domain, $account)) {
                    $counts['skipped']++;
                    $skipReasons['different_registrar_or_account']++;
                    continue;
                }
                $new = $domain === null;
                $domain ??= $owner->domains()->make(['name' => $snapshot->name, 'domain_registrar_id' => $account->domain_registrar_id]);
                $this->apply($domain, $account, $snapshot);
                $counts[$new ? 'created' : 'updated']++;
            }
            Log::channel('registrar_api')->info('registrar.import.skip_reasons', ['account_id' => $account->id, 'reasons' => $skipReasons]);
            return $counts;
        }, 3);
    }

    public function refresh(User $owner, int $domainId, int $accountId): void
    {
        $this->diagnose('refresh', $owner, $accountId, fn () => $this->performRefresh($owner, $domainId, $accountId), $domainId);
    }

    private function performRefresh(User $owner, int $domainId, int $accountId): void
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

    public function refreshDns(User $owner, int $domainId, int $accountId): void
    {
        $this->diagnose('dns', $owner,$accountId,function () use ($owner,$domainId,$accountId): void {
            $domain = Domain::query()->ownedBy($owner)->findOrFail($domainId);
            Gate::forUser($owner)->authorize('update',$domain);
            $account = $this->account($owner,$accountId);
            $driver = $this->driver($account);
            if (! $this->matches($domain,$account) || ! $driver instanceof RegRuDriver) throw new RegistrarApiException('Выберите подходящее подключение REG.RU.');
            $fields = $driver->dns($this->credentials($account),$domain->name);
            $fields['dns_public_ips'] = app(PublicDns::class)->addresses($domain->name);
            DB::transaction(function () use ($owner,$account,$domain,$fields): void {
                User::query()->whereKey($owner->id)->lockForUpdate()->firstOrFail();
                $currentAccount = $this->recheck($owner,$account);
                $current = Domain::query()->ownedBy($owner)->lockForUpdate()->findOrFail($domain->id);
                if ($current->name !== $domain->name || ! $this->matches($current,$currentAccount)) throw new RegistrarApiException('Домен был изменён. Повторите запрос.');
                if (($fields['dns_zone_status'] ?? null) !== 'available') $fields['dns_records']=null;
                $current->forceFill($fields)->save();
            },3);
        },$domainId);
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

    private function diagnose(string $operation, User $owner, int $accountId, callable $callback, ?int $domainId = null): mixed
    {
        $log = Log::channel('registrar_api');
        $context = ['operation' => $operation, 'user_id' => $owner->id, 'account_id' => $accountId, 'domain_id' => $domainId];
        $log->info('registrar.operation.started', $context);
        try {
            $result = $callback();
            $log->info('registrar.operation.completed', $context + (is_array($result) ? ['counts' => $result] : []));
            return $result;
        } catch (RegistrarApiException $e) {
            // RegistrarApiException messages are fixed by our application, never remote text.
            $log->warning('registrar.operation.failed', $context + ['reason' => $e->getMessage()]);
            throw $e;
        } catch (AuthorizationException | ModelNotFoundException $e) {
            $log->warning('registrar.operation.denied_or_missing', $context + ['exception_class' => $e::class]);
            throw $e;
        } catch (Throwable $e) {
            // SQL/HTTP exception messages and traces may include secrets or private records.
            $code = (string) $e->getCode();
            $log->error('registrar.operation.unexpected_error', $context + [
                'exception_class' => $e::class,
                'exception_code' => preg_match('/\A(?:[0-9]{1,10}|[A-Z0-9]{5})\z/', $code) ? $code : null,
                'file' => basename($e->getFile()), 'line' => $e->getLine(),
            ]);
            throw new RegistrarApiException('Внутренняя ошибка синхронизации. Подробности в журнале API регистраторов.');
        }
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
