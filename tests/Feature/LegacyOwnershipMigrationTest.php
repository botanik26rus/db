<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class LegacyOwnershipMigrationTest extends TestCase
{
    public function test_legacy_records_including_trash_are_assigned_without_data_loss(): void
    {
        $previous = config('database.default');
        config(['database.connections.ownership_test' => [
            'driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => true,
        ], 'database.default' => 'ownership_test', 'data_ownership.legacy_owner_id' => null]);
        try {
            foreach ([
                '0001_01_01_000000_create_users_table.php',
                '2026_07_03_185842_create_vk_accounts_table.php',
                '2026_12_11_150000_create_domain_registrars_table.php',
                '2026_12_11_150001_create_domains_table.php',
            ] as $file) {
                (require database_path('migrations/' . $file))->up();
            }
            $a = DB::table('users')->insertGetId(['name' => 'Owner', 'email' => 'a@example.test', 'password' => 'test']);
            $b = DB::table('users')->insertGetId(['name' => 'Other', 'email' => 'b@example.test', 'password' => 'test']);
            $registrar = DB::table('domain_registrars')->first();
            $domain = DB::table('domains')->insertGetId(['name' => 'legacy.test', 'domain_registrar_id' => $registrar->id]);
            $vk = DB::table('vk_accounts')->insertGetId(['vkid' => '123', 'token' => 'legacy-test-token', 'deleted_at' => now()]);
            $migration = require database_path('migrations/2026_12_11_160000_add_user_ownership_to_inventory.php');
            try {
                $migration->up();
                $this->fail('Ambiguous ownership should fail before modifying the schema.');
            } catch (\RuntimeException $error) {
                $this->assertStringContainsString('DB_LEGACY_OWNER_ID', $error->getMessage());
            }
            $this->assertFalse(Schema::hasColumn('users', 'is_super_admin'));
            $this->assertFalse(Schema::hasColumn('domains', 'user_id'));
            config(['data_ownership.legacy_owner_id' => (string) $a]);
            $migration->up();
            $this->assertSame($a, (int) DB::table('domains')->where('id', $domain)->value('user_id'));
            $record = DB::table('vk_accounts')->find($vk);
            $this->assertSame($a, (int) $record->user_id);
            $this->assertNotNull($record->deleted_at);
            $this->assertSame('legacy-test-token', $record->token);
            $this->assertTrue((bool) DB::table('users')->where('id', $a)->value('is_super_admin'));
            $this->assertFalse((bool) DB::table('users')->where('id', $b)->value('is_super_admin'));
        } finally {
            DB::purge('ownership_test');
            config(['database.default' => $previous, 'data_ownership.legacy_owner_id' => null]);
        }
    }
}
