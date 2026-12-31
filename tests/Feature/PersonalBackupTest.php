<?php

namespace Tests\Feature;

use App\Filament\Pages\PersonalBackups;
use App\Models\{DomainRegistrar, User};
use App\Services\Backups\{BackupArchive, BackupRestore, BackupSchema, BackupWorkbook, PersonalBackup};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Crypt, DB, Schema, Storage};
use Tests\TestCase;
use ZipArchive;

class PersonalBackupTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key'=>'base64:'.base64_encode(str_repeat('b', 32))]);
    }

    private function fixture(): User
    {
        $owner = User::factory()->create();
        $registrar = DomainRegistrar::where('name', 'REG.RU')->firstOrFail();
        $account = $owner->registrarAccounts()->create(['label'=>'Test account','domain_registrar_id'=>$registrar->id,'credentials'=>['username'=>'synthetic-login','password'=>'synthetic-api-secret']]);
        $domain = $owner->domains()->make(['name'=>'backup-example.test','domain_registrar_id'=>$registrar->id]);
        $domain->forceFill(['registrar_account_id'=>$account->id,'external_service_id'=>'5678','expires_on'=>'2027-01-01'])->save();
        $owner->emailAccounts()->create(['login'=>'backup@example.test','password'=>'synthetic-mail-secret']);
        $owner->phoneNumbers()->create(['number'=>'+79001234567','operator'=>'Example']);
        $vk = $owner->vkAccounts()->create(['vkid'=>'1234','pass'=>'synthetic-vk-password','token'=>'synthetic-vk-token','desc'=>'=1+1']);
        $vk->delete();
        return $owner;
    }

    public function test_export_is_owner_scoped_and_plain_formats_omit_secrets(): void
    {
        $owner = $this->fixture();
        $owner->forceFill(['is_super_admin'=>true])->save();
        User::factory()->create()->emailAccounts()->create(['login'=>'foreign@example.test','password'=>'foreign-secret']);
        $this->actingAs($owner);
        $this->get(PersonalBackups::getUrl(panel: 'admin'))->assertOk();
        $response = $this->post(route('personal-backup.download'), ['format'=>'json']);
        $response->assertOk()->assertHeader('Content-Type','application/json; charset=utf-8');
        $data = json_decode($response->getContent(), true, 64, JSON_THROW_ON_ERROR);
        $this->assertSame(array_keys(BackupSchema::MODULES), array_keys($data['tables']));
        $this->assertCount(1, $data['tables']['email_accounts']);
        $this->assertNotNull($data['tables']['vk_accounts'][0]['deleted_at']);
        foreach (['synthetic-mail-secret','synthetic-api-secret','synthetic-vk-password','synthetic-vk-token','foreign@example.test','foreign-secret','synthetic-login'] as $secret) $response->assertDontSee($secret, false);
        $this->assertSame($data['tables']['registrar_accounts'][0]['id'], $data['tables']['domains'][0]['registrar_account_id']);
        $this->post(route('personal-backup.download'), ['format'=>'json','include_plain_secrets'=>'yes'])->assertOk()->assertDontSee('synthetic-mail-secret', false);
    }

    public function test_restore_remaps_relations_reencrypts_and_rejects_duplicate_import(): void
    {
        $source = $this->fixture();
        $data = app(PersonalBackup::class)->snapshot($source, true);
        $target = User::factory()->create();
        $original = $source->emailAccounts()->first()->getRawOriginal('password');
        // A new installation uses a different application key.
        config(['app.key'=>'base64:'.base64_encode(str_repeat('c', 32))]);
        app()->forgetInstance('encrypter');
        Crypt::clearResolvedInstance('encrypter');
        $counts = app(BackupRestore::class)->restore($target, $data, true);
        $this->assertSame(5, array_sum($counts));
        $account = $target->registrarAccounts()->sole();
        $this->assertNotSame($data['tables']['registrar_accounts'][0]['id'], $account->id);
        $this->assertSame($account->id, $target->domains()->sole()->registrar_account_id);
        $this->assertSame('synthetic-api-secret', $account->credentials['password']);
        $this->assertSame('synthetic-mail-secret', $target->emailAccounts()->sole()->password);
        $this->assertNotSame($original, $target->emailAccounts()->sole()->getRawOriginal('password'));
        $this->assertTrue($target->vkAccounts()->withTrashed()->sole()->trashed());
        $this->assertSame('synthetic-vk-token', $target->vkAccounts()->withTrashed()->sole()->token);
        try {
            app(BackupRestore::class)->restore($target, $data, true);
            $this->fail('Duplicate import must fail');
        } catch (\Illuminate\Database\QueryException $e) {
            $this->assertSame(1, $target->emailAccounts()->count());
            $this->assertSame(1, $target->domains()->count());
        }
    }

    public function test_plain_json_cannot_restore_secrets_or_foreign_owner(): void
    {
        $source = $this->fixture();
        $target = User::factory()->create();
        $data = app(PersonalBackup::class)->snapshot($source, true);
        try {
            app(BackupRestore::class)->restore($target, $data, false);
            $this->fail('Plain secret backup must be rejected');
        } catch (\RuntimeException $e) {
            $this->assertSame(0, $target->emailAccounts()->count());
        }
        $data = app(PersonalBackup::class)->snapshot($source, false);
        $data['tables']['email_accounts'][0]['user_id'] = $source->id;
        $this->expectException(\RuntimeException::class);
        app(BackupRestore::class)->restore($target, $data, false);
    }

    public function test_full_zip_is_aes_encrypted_and_excel_has_internal_links(): void
    {
        if (! class_exists(ZipArchive::class) || ! ZipArchive::isEncryptionMethodSupported(ZipArchive::EM_AES_256, true) || ! ZipArchive::isEncryptionMethodSupported(ZipArchive::EM_AES_256, false)) $this->markTestSkipped('AES ZIP support missing');
        $data = app(PersonalBackup::class)->snapshot($this->fixture(), true);
        $path = BackupArchive::temp();
        $xlsxPath = BackupArchive::temp();
        $password = 'synthetic-archive-password-123';
        try {
            $service = app(BackupArchive::class);
            $service->write($data, app(PersonalBackup::class)->json($data), $path, $password);
            $zip = new ZipArchive;
            $this->assertTrue($zip->open($path));
            $this->assertSame(ZipArchive::EM_AES_256, $zip->statName('data.json')['encryption_method']);
            $this->assertFalse($zip->getFromName('data.json'));
            $zip->setPassword($password);
            file_put_contents($xlsxPath, $zip->getFromName('data.xlsx'));
            $zip->close();
            $this->assertSame('synthetic-mail-secret', $service->read($path, $password)['tables']['email_accounts'][0]['password']);
            $this->assertTrue($zip->open($xlsxPath));
            $this->assertStringContainsString('location=', $zip->getFromName('xl/worksheets/sheet4.xml'));
            $vkIndex = array_search('vk_accounts', array_keys(BackupSchema::MODULES), true) + 2;
            $vkSheet = $zip->getFromName('xl/worksheets/sheet'.$vkIndex.'.xml');
            $this->assertStringContainsString('=1+1', $vkSheet);
            $this->assertStringNotContainsString('<f>', $vkSheet);
            $zip->close();
            $this->expectException(\RuntimeException::class);
            $service->read($path, 'wrong-password');
        } finally { @unlink($path); @unlink($xlsxPath); }
    }

    public function test_avatar_attachment_is_restored_under_new_owner(): void
    {
        Storage::fake('local');
        $source = $this->fixture();
        $target = User::factory()->create();
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+a0E0AAAAASUVORK5CYII=');
        $path = 'vk-avatars/'.$source->id.'/synthetic.png';
        Storage::disk('local')->put($path, $png);
        $source->vkAccounts()->withTrashed()->sole()->forceFill(['private_image'=>$path])->save();
        $data = app(PersonalBackup::class)->snapshot($source, true);
        $this->assertCount(1, $data['attachments']);
        app(BackupRestore::class)->restore($target, $data, true);
        $restored = $target->vkAccounts()->withTrashed()->sole()->private_image;
        $this->assertStringStartsWith('vk-avatars/'.$target->id.'/', $restored);
        $this->assertSame($png, Storage::disk('local')->get($restored));
    }

    public function test_schema_coverage_rejects_unregistered_field(): void
    {
        BackupSchema::assertCoverage();
        Schema::table('domains', fn ($table) => $table->string('forgotten_field')->nullable());
        $this->expectException(\RuntimeException::class);
        BackupSchema::assertCoverage();
    }
    public function test_external_tables_are_never_exported_or_block_export(): void
    {
        Schema::create('links_microgreen', fn ($table) => $table->string('secret'));
        DB::table('links_microgreen')->insert(['secret'=>'external-sensitive-value']);
        Schema::create('another_external_table', fn ($table) => $table->id());
        $data = app(PersonalBackup::class)->snapshot($this->fixture(), false);
        $this->assertSame(array_keys(BackupSchema::MODULES), array_keys($data['tables']));
        $this->assertStringNotContainsString('external-sensitive-value', json_encode($data));
        $this->assertStringNotContainsString('links_microgreen', json_encode($data));
        $this->assertStringNotContainsString('another_external_table', json_encode($data));
        if (class_exists(ZipArchive::class)) {
            $path = BackupArchive::temp();
            try {
                app(BackupWorkbook::class)->write($data, $path);
                $zip = new ZipArchive;
                $this->assertTrue($zip->open($path));
                $xml = $zip->getFromName('xl/workbook.xml');
                $this->assertStringNotContainsString('links_microgreen', $xml);
                $this->assertStringNotContainsString('another_external_table', $xml);
                $zip->close();
            } finally { @unlink($path); }
        }
    }

    public function test_all_project_migration_tables_are_classified_on_clean_test_database(): void
    {
        BackupSchema::assertCoverage();
        // RefreshDatabase uses an isolated SQLite database created by our migrations.
        // This catches project-owned auxiliary tables without a Filament resource too.
        $technical = ['users','password_reset_tokens','sessions','cache','cache_locks','jobs','job_batches','failed_jobs','migrations','sqlite_sequence',...BackupSchema::TECHNICAL_TABLES];
        $actual = array_column(Schema::getTables(), 'name');
        $this->assertSame([], array_values(array_diff($actual, array_keys(BackupSchema::MODULES), $technical)));
    }

    public function test_guest_cannot_export_or_restore(): void
    {
        $this->post(route('personal-backup.download'), ['format'=>'json'])->assertRedirect('/admin/login');
        $this->post(route('personal-backup.restore'), ['confirm_restore'=>'yes'])->assertRedirect('/admin/login');
    }

    public function test_plain_zip_download_and_explicit_secret_opt_in(): void
    {
        if (! class_exists(ZipArchive::class)) $this->markTestSkipped('ZIP support missing');
        $this->actingAs($this->fixture());
        foreach ([false, true] as $include) {
            $input = ['format'=>'zip'];
            if ($include) $input['include_plain_secrets'] = 'yes';
            $response = $this->post(route('personal-backup.download'), $input)->assertOk();
            $path = $response->baseResponse->getFile()->getPathname();
            try {
                $data = app(BackupArchive::class)->read($path, '', $encrypted);
                $this->assertFalse($encrypted);
                $this->assertSame($include, $data['secrets']);
                $this->assertSame($include, array_key_exists('password', $data['tables']['email_accounts'][0]));
                if ($include) $this->assertSame('synthetic-mail-secret', $data['tables']['email_accounts'][0]['password']);
            } finally { @unlink($path); }
        }
    }

    public function test_plain_zip_restore_requires_explicit_consent_for_secrets(): void
    {
        if (! class_exists(ZipArchive::class)) $this->markTestSkipped('ZIP support missing');
        $data = app(PersonalBackup::class)->snapshot($this->fixture(), true);
        $path = BackupArchive::temp();
        try {
            app(BackupArchive::class)->write($data, app(PersonalBackup::class)->json($data), $path, '');
            $target = User::factory()->create();
            $this->actingAs($target);
            foreach ([false, true] as $confirm) {
                $file = new \Illuminate\Http\UploadedFile($path, 'backup.zip', 'application/zip', null, true);
                $input = ['backup_file'=>$file, 'confirm_restore'=>'yes'];
                if ($confirm) $input['confirm_plain_secrets'] = 'yes';
                $response = $this->post(route('personal-backup.restore'), $input)->assertRedirect();
                if (! $confirm) {
                    $response->assertSessionHas('backup_error');
                    $this->assertSame(0, $target->emailAccounts()->count());
                } else {
                    $response->assertSessionHas('backup_success');
                    $this->assertSame('synthetic-mail-secret', $target->emailAccounts()->sole()->password);
                }
            }
        } finally { @unlink($path); }
    }

    public function test_backup_diagnostics_does_not_log_raw_exception(): void
    {
        $user = User::factory()->create();
        $logger = \Mockery::mock(\Psr\Log\LoggerInterface::class);
        $logger->shouldReceive('warning')->once()->withArgs(function ($message, $context) use ($user) {
            $this->assertSame('Personal backup failed', $message);
            $this->assertSame('snapshot', $context['stage']);
            $this->assertSame('runtime_error', $context['reason']);
            $this->assertSame($user->id, $context['user_id']);
            $this->assertStringNotContainsString('secret-marker-123', json_encode($context));
            return true;
        });
        \Illuminate\Support\Facades\Log::shouldReceive('channel')->once()->with('personal_backup')->andReturn($logger);
        $id = \App\Services\Backups\BackupDiagnostics::failure('export', 'snapshot', 'zip', $user, new \RuntimeException('secret-marker-123'));
        $this->assertMatchesRegularExpression('/^[a-f0-9]{12}$/D', $id);
    }
}
