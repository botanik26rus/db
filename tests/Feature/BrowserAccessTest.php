<?php

namespace Tests\Feature;

use App\Models\{User,DomainRegistrar};
use App\Services\BrowserAccess\Accounts;
use App\Services\Backups\{BackupSchema,PersonalBackup,BackupRestore};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BrowserAccessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key'=>'base64:'.base64_encode(str_repeat('x',32))]);
    }

    public function test_origin_exact_https_only(): void
    {
        $this->assertSame('https://example.test:1500',Accounts::origin('https://EXAMPLE.test:1500/login'));
        $this->assertSame('https://example.test',Accounts::origin('https://example.test:443/login'));
        foreach(['http://example.test','https://a@example.test','https://example.test\\@other.test','https://example.test.','https://127.1','https://example.test:0'] as $url) $this->assertNull(Accounts::origin($url));
    }

    public function test_owner_scoped_matches_and_single_reveal(): void
    {
        $owner=User::factory()->create();
        $other=User::factory()->create();
        $other->forceFill(['is_super_admin'=>true])->save();
        $email=$owner->emailAccounts()->create(['login'=>'user@example.test','password'=>'synthetic-mail']);
        $site=$owner->websites()->create(['name'=>'Site','url'=>'https://example.test']);
        $account=$site->accounts()->make(['login'=>'admin','password'=>'synthetic-site','email_account_id'=>$email->id]);
        $account->user_id=$owner->id;$account->save();
        $hoster=$other->vpsHosters()->create(['name'=>'Other','website'=>'https://example.test','login'=>'other','password'=>'synthetic-other']);
        $base='/admin/browser-access-api/';
        $headers=['X-Panel-Browser-Access'=>'1','X-CSRF-TOKEN'=>'synthetic-csrf'];
        $this->getJson($base.'session',$headers)->assertUnauthorized();
        $this->actingAs($owner)->withSession(['_token'=>'synthetic-csrf']);
        $this->getJson($base.'session')->assertForbidden();
        $this->getJson($base.'session',$headers)->assertOk()->assertJsonPath('version',1);
        $this->postJson($base.'matches',['origin'=>'https://example.test'],$headers)->assertOk()->assertJsonCount(1,'accounts')->assertJsonPath('accounts.0.email','user@example.test')->assertDontSee('synthetic-site')->assertDontSee('synthetic-mail')->assertDontSee('synthetic-other');
        $this->postJson($base.'counts',[],$headers)->assertOk()->assertJsonPath('counts', ['https://example.test'=>1])->assertDontSee('admin');
        $data=['origin'=>'https://example.test','source'=>'website','id'=>$account->id];
        $this->postJson($base.'reveal',$data,$headers)->assertOk()->assertJsonPath('password','synthetic-site');
        $this->postJson($base.'reveal',$data,['X-Panel-Browser-Access'=>'1'])->assertStatus(419);
        foreach(['https://example.test.evil.test','https://example.test:1500','https://sub.example.test'] as $url) $this->postJson($base.'reveal',array_replace($data,['origin'=>$url]),$headers)->assertNotFound();
        $this->postJson($base.'reveal',['origin'=>'https://example.test','source'=>'hoster','id'=>$hoster->id],$headers)->assertNotFound();
        $account->forceFill(['browser_enabled'=>false])->save();
        $this->postJson($base.'reveal',$data,$headers)->assertNotFound();
        $account->forceFill(['browser_enabled'=>true])->save();
        $this->flushSession();
        $this->actingAs($other)->withSession(['_token'=>'synthetic-csrf']);
        $this->postJson($base.'reveal',$data,$headers)->assertNotFound();
    }

    public function test_registrar_secret_and_backup_version_9_and_legacy_8(): void
    {
        $owner=User::factory()->create();$reg=DomainRegistrar::where('name','REG.RU')->firstOrFail();
        $account=$owner->registrarAccounts()->create(['domain_registrar_id'=>$reg->id,'label'=>'Sample','credentials'=>['username'=>'api','password'=>'synthetic-api']]);
        $account->forceFill(['browser_login'=>'web','browser_password'=>'synthetic-web','browser_url'=>'https://reg.ru'])->save();
        $this->assertNotSame('synthetic-web',$account->getRawOriginal('browser_password'));
        $this->assertArrayNotHasKey('browser_password',$account->toArray());
        $this->assertSame('synthetic-web',app(Accounts::class)->reveal($owner,'registrar',$account->id,'https://reg.ru')['password']);
        $snapshot=app(PersonalBackup::class);$restore=app(BackupRestore::class);
        $plain=$snapshot->snapshot($owner,false);$full=$snapshot->snapshot($owner,true);
        $this->assertSame(9,BackupSchema::VERSION);
        $this->assertArrayNotHasKey('browser_password',$plain['tables']['registrar_accounts'][0]);
        $this->assertSame('synthetic-web',$full['tables']['registrar_accounts'][0]['browser_password']);
        $target=User::factory()->create();$restore->restore($target,$full,true);
        $this->assertSame('synthetic-web',$target->registrarAccounts()->sole()->browser_password);
        $legacy=$this->withoutBrowserFields($full);$legacy['version']=8;
        $target=User::factory()->create();$restore->restore($target,$legacy,true);
        $this->assertNull($target->registrarAccounts()->sole()->browser_password);
        $this->assertSame('synthetic-api',$target->registrarAccounts()->sole()->credentials['password']);
    }
}
