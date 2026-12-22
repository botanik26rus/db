<?php
namespace Tests\Feature;
use App\Models\{User,EmailDomain};
use App\Services\BrowserAccess\Accounts;
use App\Services\Backups\{BackupSchema,PersonalBackup,BackupRestore};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
class BrowserAccessTest extends TestCase
{
    use RefreshDatabase;
    protected function setUp(): void { parent::setUp(); config(['app.key'=>'base64:'.base64_encode(str_repeat('x',32))]); }
    private function domain(User $user, string $host='mail.example.test'): EmailDomain {
        $d=new EmailDomain(['name'=>'example.test','webmail_host'=>$host]);$d->user_id=$user->id;$d->save();return $d;
    }
    public function test_mail_and_website_owner_scoped_matches(): void
    {
        $owner=User::factory()->create();$other=User::factory()->create();
        $d=$this->domain($owner);$foreign=$this->domain($other);
        $mail=$owner->emailAccounts()->create(['login'=>'user@example.test','email_domain_id'=>$d->id,'password'=>'synthetic-mail']);
        $other->emailAccounts()->create(['login'=>'other@example.test','email_domain_id'=>$foreign->id,'password'=>'synthetic-other']);
        $site=$owner->websites()->create(['name'=>'Site','url'=>'https://mail.example.test']);
        $account=$site->accounts()->make(['login'=>'admin','password'=>'synthetic-site','email_account_id'=>$mail->id]);$account->user_id=$owner->id;$account->save();
        $base='/admin/browser-access-api/';$h=['X-Panel-Browser-Access'=>'1','X-CSRF-TOKEN'=>'synthetic-csrf'];
        $this->getJson($base.'session',$h)->assertUnauthorized();
        $this->actingAs($owner)->withSession(['_token'=>'synthetic-csrf']);
        $this->getJson($base.'session',$h)->assertOk()->assertJsonPath('version',3);
        $this->postJson($base.'counts',[],$h)->assertOk()->assertJsonPath('counts',['https://mail.example.test'=>2,'http://mail.example.test'=>1]);
        foreach(['https','http'] as $scheme) $this->postJson($base.'matches',['origin'=>$scheme.'://mail.example.test'],$h)->assertOk()->assertJsonCount($scheme==='https'?2:1,'accounts')->assertJsonPath('accounts.0.email','user@example.test')->assertJsonPath('accounts.0.login','user')->assertDontSee('synthetic-mail');
        $payload=['source'=>'email','id'=>$mail->id,'origin'=>'https://mail.example.test'];
        $this->postJson($base.'reveal',$payload,$h)->assertOk()->assertJsonPath('password','synthetic-mail');
        $this->postJson($base.'reveal',array_replace($payload,['origin'=>'http://mail.example.test']),$h)->assertForbidden();
        foreach(['https://mail.example.test.evil.test','https://mail.example.test:1500','https://sub.mail.example.test'] as $url) $this->postJson($base.'reveal',array_replace($payload,['origin'=>$url]),$h)->assertNotFound();
        $this->postJson($base.'reveal',array_replace($payload,['source'=>'website','id'=>$account->id]),$h)->assertOk()->assertJsonPath('password','synthetic-site');
        $this->postJson($base.'reveal',$payload,['X-Panel-Browser-Access'=>'1'])->assertStatus(419);
        $this->flushSession();$this->actingAs($other)->withSession(['_token'=>'synthetic-csrf']);
        $this->postJson($base.'reveal',$payload,$h)->assertNotFound();
    }
    public function test_social_login_or_email_and_required_password(): void
    {
        $u=User::factory()->create();
        $u->vkAccounts()->create(['vkid'=>'123','email'=>'vk@example.test','pass'=>'synthetic-vk','token'=>'']);
        $u->vkAccounts()->create(['vkid'=>'124','login'=>'123456','pass'=>'synthetic-vk2','token'=>'']);
        $u->vkAccounts()->create(['vkid'=>'125','login'=>'missing','token'=>'']);
        $u->okAccounts()->create(['okid'=>'123','login'=>'ok@example.test','pass'=>'synthetic-ok']);
        $accounts=app(Accounts::class);
        foreach (['https://vk.com','https://vk.ru','https://id.vk.ru'] as $origin) {
            $rows=$accounts->matches($u,$origin);
            $this->assertCount(2,$rows);
            $this->assertSame('vk@example.test',$rows[0]['login']);
            $this->assertSame('123456',$rows[1]['login']);
        }
        $this->assertCount(1,$accounts->matches($u,'https://ok.ru'));
        $this->assertSame([],$accounts->matches($u,'https://vk.ru.example.test'));
    }

    public function test_mail_domain_backup_and_legacy_upgrade(): void
    {
        $u=User::factory()->create();$d=$this->domain($u);
        $u->emailAccounts()->create(['login'=>'user@example.test','email_domain_id'=>$d->id,'password'=>'synthetic-mail']);
        $snap=app(PersonalBackup::class)->snapshot($u,true);$this->assertSame(15,BackupSchema::VERSION);
        $target=User::factory()->create();app(BackupRestore::class)->restore($target,$snap,true);
        $this->assertSame('mail.example.test',$target->emailAccounts()->sole()->emailDomain->webmail_host);
        $this->assertSame('synthetic-mail',$target->emailAccounts()->sole()->password);
        $snap['version']=9; unset($snap['tables']['hestia_connections']); foreach (\App\Services\Backups\BackupSchema::OK_TABLES as $table) unset($snap['tables'][$table]);unset($snap['tables']['email_domains'],$snap['tables']['email_accounts'][0]['email_domain_id'],$snap['tables']['vk_account_groups']);
        foreach ($snap['tables']['vk_accounts'] as &$row) unset($row['groups_synced_at'],$row['phone_number_id']); unset($row);
        $legacy=User::factory()->create();app(BackupRestore::class)->restore($legacy,$snap,true);
        $this->assertSame('example.test',$legacy->emailAccounts()->sole()->emailDomain->name);
        $this->assertNull($legacy->emailAccounts()->sole()->emailDomain->webmail_host);
    }
}
