<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    //
    // Test helper for fixtures representing formats older than browser-access v9.
    protected function withoutBrowserFields(array $data): array
    {
        foreach (\App\Services\Backups\BackupSchema::BROWSER_TABLES as $table) {
            if (!isset($data['tables'][$table])) continue;
            foreach ($data['tables'][$table] as &$row) {
                unset($row['browser_enabled'],$row['browser_url'],$row['browser_login'],$row['browser_password']);
            }
            unset($row);
        }
        unset($data['tables']['email_domains']);
        foreach ($data['tables']['email_accounts'] as &$row) unset($row['email_domain_id']);
        unset($row);
        return $data;
    }
}

