<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    //
    protected function withoutTelegramAndHestia(array $data): array
    {
        foreach ([...\App\Services\Backups\BackupSchema::TELEGRAM_TABLES,...\App\Services\Backups\BackupSchema::TELEGRAM_V17_TABLES] as $table) unset($data['tables'][$table]);
        unset($data['tables']['hestia_connections']);
        foreach ($data['tables']['email_domains'] ?? [] as $i => $row) {
            unset($data['tables']['email_domains'][$i]['hestia_connection_id'], $data['tables']['email_domains'][$i]['hestia_user'], $data['tables']['email_domains'][$i]['hestia_status']);
        }
        foreach ($data['tables']['email_accounts'] ?? [] as $i => $row) unset($data['tables']['email_accounts'][$i]['hestia_status']);
        return $data;
    }

    // Test helper for fixtures representing formats older than browser-access v9 (including v11 groups).
    protected function withoutBrowserFields(array $data): array
    {
        $data = $this->withoutTelegramAndHestia($data);
        foreach (\App\Services\Backups\BackupSchema::BROWSER_TABLES as $table) {
            if (!isset($data['tables'][$table])) continue;
            foreach ($data['tables'][$table] as &$row) {
                unset($row['browser_enabled'],$row['browser_url'],$row['browser_login'],$row['browser_password']);
            }
            unset($row);
        }
        foreach (\App\Services\Backups\BackupSchema::OK_TABLES as $table) unset($data['tables'][$table]);
        unset($data['tables']['email_domains'], $data['tables']['vk_account_groups']);
        foreach ($data['tables']['vk_accounts'] as &$row) unset($row['groups_synced_at'],$row['phone_number_id']);
        unset($row);
        foreach ($data['tables']['email_accounts'] as &$row) unset($row['email_domain_id']);
        unset($row);
        return $data;
    }
}

