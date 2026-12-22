<?php
namespace Tests\Feature;

use App\Jobs\{MonitorVkStats,MonitorVkToken};
use App\Models\{DomainRegistrar,User};
use App\Services\Backups\{BackupRestore,BackupSchema,PersonalBackup};
use App\Services\Registrars\{DomainSynchronizer,RegRuDriver};
use App\Services\Vk\VkMonitor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\{Http,Queue};
use Tests\TestCase;

class InventoryMonitoringTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key'=>'base64:'.base64_encode(str_repeat('m',32)), 'vk_monitor.enabled'=>true]);
        Http::preventStrayRequests();
    }

    public function test_token_and_stats_are_separate_and_counts_are_not_people_lists(): void
    {
        $owner=User::factory()->create();
        $account=$owner->vkAccounts()->create(['vkid'=>'123','token'=>'synthetic-test-token']);
        Http::fake([
            'https://api.vk.com/method/users.get'=>Http::sequence()
                ->push(['response'=>[['id'=>123,'screen_name'=>'test']]])
                ->push(['response'=>[['id'=>123,'screen_name'=>'test','photo_200'=>'https://sun.example.test/photo.jpg','online'=>1,'last_seen'=>['time'=>1700000000],'followers_count'=>37]]]),
            'https://api.vk.com/method/friends.get'=>Http::response(['response'=>['count'=>12,'items'=>[55]]]),
        ]);
        (new MonitorVkToken($owner->id,$account->id))->handle(app(VkMonitor::class));
        $this->assertSame('valid',$account->fresh()->token_status);
        $this->assertNull($account->fresh()->stats_checked_at);
        (new MonitorVkStats($owner->id,$account->id))->handle(app(VkMonitor::class));
        $account->refresh();
        $this->assertSame(12,$account->friendsget);
        $this->assertSame(37,$account->followers);
        $this->assertTrue($account->vk_online);
        $this->assertSame(1700000000,$account->vk_last_seen_at->timestamp);
        $this->assertSame('https://sun.example.test/photo.jpg',$account->vk_photo_url);
        $this->assertNull($account->friends);
        Http::assertSent(fn(Request $request)=>str_ends_with($request->url(),'/users.get') && !isset($request['user_ids']) && $request->method()==='POST');
        Http::assertSentCount(3);
    }

    public function test_invalid_mismatch_and_transient_errors_are_distinct_and_change_resets_status(): void
    {
        $account=User::factory()->create()->vkAccounts()->create(['vkid'=>'123','token'=>'fake','followers'=>9]);
        Http::fake(['https://api.vk.com/method/users.get'=>Http::sequence()->push(['error'=>['error_code'=>6]])->push(['error'=>['error_code'=>5]])->push(['response'=>[['id'=>999]]])->push(['response'=>[['id'=>123]]])]);
        $monitor=app(VkMonitor::class);
        foreach (['error','invalid','mismatch','valid'] as $status) {
            $monitor->check($account->fresh());
            $this->assertSame($status,$account->fresh()->token_status);
        }
        $account->refresh()->update(['token'=>'new-fake']);
        $this->assertNull($account->fresh()->token_status);
        $this->assertFalse($account->fresh()->check_token);
        $this->assertSame(9,$account->fresh()->followers);
    }

    public function test_scheduler_limits_and_skips_deleted_and_stats_without_verified_token(): void
    {
        Queue::fake();
        config(['vk_monitor.token_checks_per_minute'=>1,'vk_monitor.stats_checks_per_minute'=>2]);
        $owner=User::factory()->create();
        $first=$owner->vkAccounts()->create(['vkid'=>'1','token'=>'x']);
        $valid=$owner->vkAccounts()->create(['vkid'=>'2','token'=>'y','token_status'=>'valid','check_token'=>true,'token_checked_at'=>now()]);
        $owner->vkAccounts()->create(['vkid'=>'3','token'=>'z'])->delete();
        $this->artisan('vk:monitor-dispatch')->assertSuccessful();
        Queue::assertPushed(MonitorVkToken::class,fn($job)=>$job->accountId===$first->id && $job->ownerId===$owner->id && $job->queue==='vk-tokens');
        Queue::assertPushed(MonitorVkStats::class,fn($job)=>$job->accountId===$valid->id && $job->queue==='vk-stats');
        Queue::assertPushed(MonitorVkToken::class,1);
        Queue::assertPushed(MonitorVkStats::class,1);
        $other=User::factory()->create();
        (new MonitorVkToken($other->id,$first->id))->handle(app(VkMonitor::class));
        Http::assertNothingSent();
    }

    public function test_regru_reads_ns_and_zone_and_handles_external_zone(): void
    {
        $ns=['result'=>'success','answer'=>['domains'=>[['dname'=>'example.test','result'=>'success','nss'=>[['ns'=>'ns1.reg.ru'],['ns'=>'ns2.reg.ru']]]]]];
        $zone=['result'=>'success','answer'=>['domains'=>[['dname'=>'example.test','result'=>'success','rrs'=>[['rectype'=>'A','subname'=>'@','content'=>'192.0.2.1']]]]]];
        Http::fake([
            'https://api.reg.ru/api/regru2/domain/get_nss'=>Http::response($ns),
            'https://api.reg.ru/api/regru2/zone/get_resource_records'=>Http::sequence()->push($zone)->push(['result'=>'error','error_code'=>'ACCESS_DENIED']),
        ]);
        $driver=app(RegRuDriver::class);
        $credentials=['username'=>'synthetic','password'=>'synthetic-secret'];
        $data=$driver->dns($credentials,'example.test');
        $this->assertSame("ns1.reg.ru\nns2.reg.ru",$data['dns_nameservers']);
        $this->assertSame('available',$data['dns_zone_status']);
        $this->assertSame('192.0.2.1',json_decode($data['dns_records'],true)[0]['content']);
        $data=$driver->dns($credentials,'example.test');
        $this->assertSame('zone_unavailable',$data['dns_zone_status']);
        $this->assertArrayNotHasKey('dns_records',$data);
        Http::assertSent(fn(Request $request)=>$request['domain_name']==='example.test');
    }

    public function test_foreign_domain_cannot_be_refreshed(): void
    {
        $owner=User::factory()->create();
        $foreign=User::factory()->create();
        $reg=DomainRegistrar::where('name','REG.RU')->firstOrFail();
        $account=$owner->registrarAccounts()->create(['label'=>'test','domain_registrar_id'=>$reg->id,'credentials'=>['username'=>'synthetic','password'=>'secret']]);
        $domain=$foreign->domains()->create(['name'=>'example.test','domain_registrar_id'=>$reg->id]);
        try {
            app(DomainSynchronizer::class)->refreshDns($owner,$domain->id,$account->id);
            $this->fail('Foreign domain must not be updated');
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException) {
            $this->assertNull($domain->fresh()->dns_checked_at);
            Http::assertNothingSent();
        }
    }

    public function test_v4_backup_remains_compatible_and_restored_token_is_unverified(): void
    {
        $owner=User::factory()->create();
        $owner->vkAccounts()->create(['vkid'=>'123','token'=>'synthetic-token','token_status'=>'valid','check_token'=>true]);
        $reg=DomainRegistrar::where('name','REG.RU')->firstOrFail();
        $domain=$owner->domains()->create(['name'=>'example.test','domain_registrar_id'=>$reg->id]);
        $domain->forceFill(['dns_nameservers'=>'ns1.reg.ru'])->save();
        $data=app(PersonalBackup::class)->snapshot($owner,true);
        $this->assertSame(14,$data['version']);
        $target=User::factory()->create();
        app(BackupRestore::class)->restore($target,$data,true);
        $this->assertSame('ns1.reg.ru',$target->domains()->sole()->dns_nameservers);
        $this->assertNull($target->vkAccounts()->sole()->token_status);
        $data['version']=4; unset($data['tables']['hestia_connections']);
        $data = $this->withoutBrowserFields($data);
        foreach(BackupSchema::VK_TASK_DEFAULTS as $table=>$defaults) { foreach($data['tables'][$table] as &$row) $row=array_diff_key($row,$defaults); unset($row); }
        foreach (BackupSchema::OAUTH_TABLES as $table) unset($data['tables'][$table]);
        foreach (BackupSchema::MONITOR_DEFAULTS as $table=>$defaults) foreach ($data['tables'][$table] as &$row) { $row=array_diff_key($row,$defaults); unset($row); }
        $target=User::factory()->create();
        app(BackupRestore::class)->restore($target,$data,true);
        $this->assertNull($target->domains()->sole()->dns_nameservers);
        $this->assertSame('synthetic-token',$target->vkAccounts()->sole()->token);
    }
}
