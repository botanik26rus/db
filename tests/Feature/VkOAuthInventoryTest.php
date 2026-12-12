<?php
namespace Tests\Feature;

use App\Models\{User,VkApplication,VkAccountToken};
use App\Services\Vk\{VkOAuth,VkMonitor,VkApiException};
use App\Services\Backups\{PersonalBackup,BackupRestore,BackupSchema};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Http,Gate,Queue};
use Tests\TestCase;

class VkOAuthInventoryTest extends TestCase
{
    use RefreshDatabase;
    private function application(User $user,string $id,string $mode='classic'): VkApplication
    {
        return $user->vkApplications()->create(['name'=>'Test '.$id,'client_id'=>$id,'mode'=>$mode,'client_secret'=>'fake-secret','scope'=>'friends,email','api_version'=>'5.199']);
    }
    public function test_multiple_applications_and_tokens_preserve_existing_account_and_legacy_token(): void
    {
        $user=User::factory()->create(); $a=$this->application($user,'111'); $b=$this->application($user,'222','vkid');
        $account=$user->vkAccounts()->create(['vkid'=>'123','username'=>'Original','token'=>'legacy-token']);
        $service=app(VkOAuth::class);
        $service->store($user->id,$a,null,false,['access_token'=>'first-token','expires_in'=>0],['id'=>'123'],null);
        $service->store($user->id,$b,$account->id,true,['access_token'=>'second-token','refresh_token'=>'refresh-token','expires_in'=>3600],['id'=>'123'],'device');
        $account->refresh(); $this->assertSame(1,$user->vkAccounts()->count()); $this->assertSame('Original',$account->username);
        $this->assertSame('legacy-token',$account->token); $this->assertSame(2,$account->oauthTokens()->count());
        $token=$account->primaryOauthToken(); $this->assertSame($b->id,$token->vk_application_id); $this->assertSame('second-token',$token->access_token);
        $this->assertNotSame('second-token',$token->getRawOriginal('access_token')); $this->assertArrayNotHasKey('access_token',$token->toArray());
        $this->assertNotSame('fake-secret',$a->getRawOriginal('client_secret')); $this->assertArrayNotHasKey('client_secret',$a->toArray());
        $other=User::factory()->create(); $this->assertFalse(Gate::forUser($other)->allows('view',$a)); $this->assertFalse(Gate::forUser($other)->allows('view',$token));
        $service->store($user->id,$b,$account->id,false,['access_token'=>'third-token','expires_in'=>3600],['id'=>'123'],'device');
        $this->assertSame(2,$account->oauthTokens()->count()); $this->assertSame('third-token',$account->primaryOauthToken()->access_token);
    }
    public function test_pkce_parameters_and_refresh_rotation(): void
    {
        $user=User::factory()->create(); $app=$this->application($user,'111','vkid'); $service=app(VkOAuth::class);
        parse_str(parse_url($service->authorizeUrl($app,'state','verifier'),PHP_URL_QUERY),$query);
        $this->assertSame('code',$query['response_type']); $this->assertSame(VkOAuth::challenge('verifier'),$query['code_challenge']); $this->assertArrayNotHasKey('client_secret',$query);
        $account=$service->store($user->id,$app,null,true,['access_token'=>'old','refresh_token'=>'old-refresh','expires_in'=>20],['id'=>'123'],'device');
        Http::fake(['https://id.vk.ru/oauth2/auth'=>function($request){$this->assertSame('old-refresh',$request['refresh_token']);$this->assertSame('refresh_token',$request['grant_type']);return Http::response(['access_token'=>'new','refresh_token'=>'new-refresh','expires_in'=>3600,'state'=>$request['state'],'user_id'=>123]);},'https://id.vk.ru/oauth2/user_info'=>Http::response(['user'=>['user_id'=>'123']])]);
        $service->refresh($account->primaryOauthToken()); $entry=$account->primaryOauthToken();
        $this->assertSame('new',$entry->access_token);$this->assertSame('new-refresh',$entry->refresh_token);$this->assertTrue($entry->expires_at->isFuture());
        app(VkMonitor::class)->checkEntry($entry);$this->assertSame('valid',$account->fresh()->token_status);
        $service->refresh($entry->fresh());Http::assertSentCount(2);
    }
    public function test_authorization_cannot_target_another_owner_or_accept_wrong_state(): void
    {
        $user=User::factory()->create(); $other=User::factory()->create();$app=$this->application($user,'111');$foreign=$this->application($other,'222');
        $this->actingAs($user)->post(route('vk.oauth.start'),['application'=>$foreign->id])->assertNotFound();
        Http::fake();
        $this->post(route('vk.oauth.start'),['application'=>$app->id])->assertRedirect();
        $this->post(route('vk.oauth.legacy'),['state'=>'wrong','access_token'=>'fake','user_id'=>123])->assertRedirect();
        Http::assertNothingSent();$this->assertSame(0,VkAccountToken::count());
    }
    public function test_backup_round_trip_encrypts_secrets_and_v5_restores(): void
    {
        $user=User::factory()->create();$app=$this->application($user,'111');app(VkOAuth::class)->store($user->id,$app,null,true,['access_token'=>'fake','expires_in'=>0],['id'=>'123'],null);
        $snapshot=app(PersonalBackup::class);$restore=app(BackupRestore::class);$plain=$snapshot->snapshot($user,false);$full=$snapshot->snapshot($user,true);
        $this->assertSame(6,$full['version']);$this->assertArrayNotHasKey('access_token',$plain['tables']['vk_account_tokens'][0]);$this->assertSame('fake',$full['tables']['vk_account_tokens'][0]['access_token']);
        $target=User::factory()->create();$restore->restore($target,$full,true);$entry=$target->vkAccountTokens()->sole();$this->assertSame('fake',$entry->access_token);$this->assertNotSame($user->vkAccountTokens()->sole()->getRawOriginal('access_token'),$entry->getRawOriginal('access_token'));$this->assertNull($entry->checked_at);
        $empty=User::factory()->create();$restore->restore($empty,$plain,false);$this->assertNull($empty->vkAccountTokens()->sole()->access_token);$this->assertNull($empty->vkAccountTokens()->sole()->is_primary);
        $legacy=$plain;$legacy['version']=5;foreach(BackupSchema::OAUTH_TABLES as $table)unset($legacy['tables'][$table]);$old=User::factory()->create();$restore->restore($old,$legacy,false);$this->assertSame(1,$old->vkAccounts()->count());$this->assertSame(0,$old->vkApplications()->count());
    }
}
