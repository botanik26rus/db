<?php

namespace Tests\Feature;

use App\Filament\Resources\{VpsHosterResource, VpsServerResource};
use App\Filament\Resources\VpsHosterResource\Pages\{CreateVpsHoster, EditVpsHoster};
use App\Filament\Resources\VpsServerResource\Pages\{CreateVpsServer, EditVpsServer};
use App\Filament\Resources\VpsServerResource\RelationManagers\AccountsRelationManager;
use App\Models\User;
use App\Services\Backups\{BackupRestore, BackupSchema, PersonalBackup};
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class VpsInventoryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => 'base64:'.base64_encode(str_repeat('x', 32))]);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    private function fixture(): array
    {
        $owner = User::factory()->create();
        $email = $owner->emailAccounts()->create(['login'=>'vps@example.test', 'password'=>'synthetic-mail']);
        $hoster = $owner->vpsHosters()->create(['name'=>'Test hoster', 'email_account_id'=>$email->id, 'login'=>'panel-user', 'password'=>'synthetic-panel']);
        $server = $owner->vpsServers()->create(['name'=>'Test VPS', 'vps_hoster_id'=>$hoster->id, 'country'=>'Germany', 'city'=>'Berlin', 'ip_addresses'=>"192.0.2.1, 2001:0db8::1\n192.0.2.1", 'monthly_cost'=>'12.50', 'currency'=>'EUR', 'last_paid_on'=>'2026-01-31', 'notes'=>'Test notes']);
        $account = $server->accounts()->make(['login'=>'root', 'password'=>'synthetic-server']);
        $account->user_id = $owner->id;
        $account->save();
        return [$owner, $email, $hoster, $server, $account];
    }

    public function test_payment_calendar_and_ip_normalization(): void
    {
        [, , , $server] = $this->fixture();
        $this->assertSame("192.0.2.1\n2001:db8::1", $server->ip_addresses);
        $this->assertSame('2026-02-28', $server->nextPayment()->format('Y-m-d'));
        foreach (['2026-02-20'=>['gray',8], '2026-02-21'=>['warning',7], '2026-02-24'=>['warning',4], '2026-02-25'=>['danger',3], '2026-02-28'=>['danger',0], '2026-03-01'=>['danger',-1]] as $date => [$color,$days]) {
            $this->travelTo(\Illuminate\Support\Carbon::parse($date.' 12:00:00'));
            $this->assertSame($color, $server->paymentColor());
            $this->assertSame($days, $server->daysUntilPayment());
        }
        $this->travelBack();
        $this->expectException(ValidationException::class);
        $server->update(['ip_addresses'=>'not-an-ip']);
    }

    public function test_separate_encrypted_accesses_and_owner_only_relationships(): void
    {
        [$owner, $email, $hoster, $server, $account] = $this->fixture();
        foreach ([[$hoster,'synthetic-panel'], [$account,'synthetic-server']] as [$record,$secret]) {
            $this->assertNotSame($secret, $record->getRawOriginal('password'));
            $this->assertSame($secret, $record->fresh()->password);
            $this->assertArrayNotHasKey('password', $record->toArray());
        }
        $admin = User::factory()->create();
        $admin->forceFill(['is_super_admin'=>true])->save();
        $this->actingAs($admin);
        foreach ([$hoster, $server, $account] as $record) $this->assertFalse(Gate::allows('view', $record));
        $this->assertSame(0, VpsHosterResource::getEloquentQuery()->count());
        $this->assertSame(0, VpsServerResource::getEloquentQuery()->count());
        foreach ([[$hoster,VpsHosterResource::class],[$server,VpsServerResource::class]] as [$record,$resource]) {
            $this->assertContains($this->get($resource::getUrl('edit',['record'=>$record],panel:'admin'))->getStatusCode(), [403,404]);
        }
        try {
            $admin->vpsHosters()->create(['name'=>'Wrong email','email_account_id'=>$email->id]);
            $this->fail('Foreign email accepted');
        } catch (ValidationException) { $this->assertSame(0, $admin->vpsHosters()->count()); }
        try {
            $admin->vpsServers()->create(['name'=>'Wrong hoster','vps_hoster_id'=>$hoster->id]);
            $this->fail('Foreign hoster accepted');
        } catch (ValidationException) { $this->assertSame(0, $admin->vpsServers()->count()); }
        $this->expectException(ValidationException::class);
        $foreign = $admin->vpsServerAccounts()->make(['login'=>'foreign']);
        $foreign->vps_server_id = $server->id;
        $foreign->save();
    }

    public function test_filament_forms_and_related_accounts(): void
    {
        [$owner, $email, $hoster, $server, $account] = $this->fixture();
        $this->actingAs($owner);
        $this->get(VpsHosterResource::getUrl('index',panel:'admin'))->assertOk()->assertDontSee('synthetic-panel');
        $this->get(VpsServerResource::getUrl('index',panel:'admin'))->assertOk()->assertDontSee('synthetic-server');
        Livewire::test(CreateVpsHoster::class)->fillForm(['name'=>'No email hoster','password'=>'new-panel'])->call('create')->assertHasNoFormErrors();
        $this->assertNull($owner->vpsHosters()->where('name','No email hoster')->sole()->email_account_id);
        Livewire::test(EditVpsHoster::class,['record'=>$hoster->getRouteKey()])->fillForm(['password'=>''])->call('save')->assertHasNoFormErrors();
        $this->assertSame('synthetic-panel',$hoster->fresh()->password);
        Livewire::test(CreateVpsServer::class)->fillForm(['name'=>'New VPS','vps_hoster_id'=>$hoster->id,'currency'=>'RUB','ip_addresses'=>'192.0.2.25'])->call('create')->assertHasNoFormErrors();
        $this->assertSame(2,$hoster->servers()->count());
        Livewire::test(AccountsRelationManager::class,['ownerRecord'=>$server,'pageClass'=>EditVpsServer::class])
            ->assertCanSeeTableRecords([$account])->assertDontSee('synthetic-server')
            ->callAction(TestAction::make('create')->table(), data:['login'=>'deploy','password'=>'synthetic-deploy'])
            ->assertHasNoActionErrors();
        $this->assertSame('synthetic-deploy',$server->accounts()->where('login','deploy')->sole()->password);
        $this->assertFalse(Gate::allows('delete',$hoster));
        $email->delete();
        $this->assertNull($hoster->fresh()->email_account_id);
        $server->delete();
        $this->assertSame(0,$owner->vpsServerAccounts()->count());
    }

    public function test_backup_round_trip_links_secrets_and_legacy_version(): void
    {
        [$owner, , $hoster, $server, $account] = $this->fixture();
        BackupSchema::assertCoverage();
        $other = User::factory()->create();
        $other->vpsHosters()->create(['name'=>'Foreign hoster','password'=>'foreign-secret']);
        $plain = app(PersonalBackup::class)->snapshot($owner,false);
        $this->assertArrayNotHasKey('password',$plain['tables']['vps_hosters'][0]);
        $this->assertArrayNotHasKey('password',$plain['tables']['vps_server_accounts'][0]);
        $this->assertStringNotContainsString('synthetic-server',json_encode($plain));
        if (class_exists(\ZipArchive::class)) {
            $path = \App\Services\Backups\BackupArchive::temp();
            try {
                app(\App\Services\Backups\BackupWorkbook::class)->write($plain, $path);
                $zip = new \ZipArchive;
                $this->assertTrue($zip->open($path));
                $sheet = fn (string $table) => $zip->getFromName('xl/worksheets/sheet'.(array_search($table, array_keys(BackupSchema::MODULES), true)+2).'.xml');
                $this->assertStringContainsString('Электронная почта', $sheet('vps_hosters'));
                $this->assertStringContainsString('Хостеры', $sheet('vps_servers'));
                $this->assertStringContainsString('VPS-серверы', $sheet('vps_server_accounts'));
                $this->assertStringNotContainsString('synthetic-server', $sheet('vps_server_accounts'));
                $zip->close();
            } finally { @unlink($path); }
        }
        $full = app(PersonalBackup::class)->snapshot($owner,true);
        $this->assertSame('synthetic-panel',$full['tables']['vps_hosters'][0]['password']);
        $this->assertSame('synthetic-server',$full['tables']['vps_server_accounts'][0]['password']);
        $this->assertCount(1,$full['tables']['vps_hosters']);
        app(BackupRestore::class)->restore($other,$full,true);
        $restored = $other->vpsServers()->sole();
        $this->assertNotSame($server->id,$restored->id);
        $this->assertSame($other->id,$restored->hoster->user_id);
        $this->assertSame($other->emailAccounts()->sole()->id,$restored->hoster->email_account_id);
        $this->assertSame('synthetic-panel',$restored->hoster->password);
        $this->assertNotSame($hoster->getRawOriginal('password'),$restored->hoster->getRawOriginal('password'));
        $this->assertSame('synthetic-server',$restored->accounts()->sole()->password);
        $this->assertNotSame($account->getRawOriginal('password'),$restored->accounts()->sole()->getRawOriginal('password'));
        $plainTarget = User::factory()->create();
        app(BackupRestore::class)->restore($plainTarget,$plain,false);
        $this->assertNull($plainTarget->vpsServers()->sole()->hoster->password);
        $this->assertNull($plainTarget->vpsServerAccounts()->sole()->password);
        $legacy = $plain;
        $legacy['version'] = 1; $legacy=$this->withoutTelegramAndHestia($legacy);
        $legacy = $this->withoutBrowserFields($legacy);
        foreach ([...BackupSchema::OAUTH_TABLES, ...BackupSchema::WEBSITE_TABLES, ...BackupSchema::VPS_TABLES, ...BackupSchema::MOBILE_TABLES] as $table) unset($legacy['tables'][$table]);
        foreach ($legacy['tables']['phone_numbers'] as &$row) { foreach (array_keys(BackupSchema::MOBILE_NUMBER_DEFAULTS) as $field) unset($row[$field]); }
        unset($row);
        $legacyTarget = User::factory()->create();
        foreach (BackupSchema::VK_TASK_DEFAULTS as $table=>$defaults) { if (!isset($legacy['tables'][$table])) continue; foreach($legacy['tables'][$table] as &$row) $row=array_diff_key($row,$defaults); unset($row); }
        foreach (BackupSchema::MONITOR_DEFAULTS as $table=>$defaults) { foreach ($legacy['tables'][$table] as &$row) { $row = array_diff_key($row,$defaults); } unset($row); }
        app(BackupRestore::class)->restore($legacyTarget,$legacy,false);
        $this->assertSame(1,$legacyTarget->emailAccounts()->count());
        $this->assertSame(0,$legacyTarget->vpsServers()->count());
    }
}
