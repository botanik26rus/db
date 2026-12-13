<?php
namespace Tests\Feature;

use App\Models\{User,VkAccountToken};
use App\Services\Vk\{VkOAuth,VkManualTokens,VkTokenPermissions,VkFriendRequests,VkApiException};
use App\Services\Backups\{PersonalBackup,BackupRestore};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB,Http,Cache};
use Tests\TestCase;

class VkUnifiedTokensTest extends TestCase
{
    use RefreshDatabase;
    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key'=>'base64:'.base64_encode(str_repeat('v',32))]);
        Http::preventStrayRequests();
    }
    private function application(User $user, string $client='123')
    {
        return $user->vkApplications()->create(['name'=>'Основной','client_id'=>$client,'mode'=>'classic','api_version'=>'5.199']);
    }
    public function test_legacy_and_manual_tokens_are_separate_from_oauth_and_secrets_are_encrypted(): void
    {
        $user=User::factory()->create(); $app=$this->application($user);
        $account=$user->vkAccounts()->create(['vkid'=>'123','token'=>'legacy-secret']);
        $oauth=app(VkOAuth::class);
        $oauth->store($user->id,$app,$account->id,true,['access_token'=>'oauth-secret'],['id'=>'123'],null);
        $manual=app(VkManualTokens::class);
        $legacy=$manual->add($account->fresh(),$app->id,null,true);
        Http::fake(['https://api.vk.com/method/users.get'=>Http::response(['response'=>[['id'=>123]]])]);
        $added=$manual->add($account->fresh(),$app->id,'manual-secret');
        $this->assertSame('',$account->fresh()->token);
        $this->assertSame('legacy',$legacy->source); $this->assertSame('legacy-secret',$legacy->access_token);
        $this->assertNotSame('legacy-secret',$legacy->getRawOriginal('access_token'));
        $this->assertSame('manual',$added->source);
        $oauth->store($user->id,$app,$account->id,false,['access_token'=>'oauth-new'],['id'=>'123'],null);
        $this->assertSame(3,$account->oauthTokens()->count());
        $this->assertSame('oauth-new',$account->primaryOauthToken()->access_token);
        $this->assertSame('legacy-secret',$legacy->fresh()->access_token);
        $this->assertSame('manual-secret',$added->fresh()->access_token);
    }
    public function test_permission_mask_and_api_error_are_distinct(): void
    {
        $user=User::factory()->create(); $app=$this->application($user);
        $account=app(VkOAuth::class)->store($user->id,$app,null,true,['access_token'=>'token'],['id'=>'123'],null);
        $entry=$account->primaryOauthToken();
        Http::fake(['https://api.vk.com/method/users.get'=>Http::response(['response'=>[['id'=>123]]]),'https://api.vk.com/method/account.getAppPermissions'=>Http::sequence()->push(['response'=>4162])->push(['error'=>['error_code'=>7]])]);
        $service=app(VkTokenPermissions::class); $service->check($entry);
        $this->assertSame(['friends','stories','messages'],VkTokenPermissions::names($entry->fresh()->permissions_mask));
        $service->check($entry->fresh());
        $this->assertNull($entry->fresh()->permissions_mask); $this->assertSame('vk_7',$entry->fresh()->permissions_error);
    }
    public function test_selected_friend_token_does_not_fall_back_to_other_token(): void
    {
        $user=User::factory()->create(); $a=$this->application($user,'111'); $b=$this->application($user,'222');
        $oauth=app(VkOAuth::class); $account=$oauth->store($user->id,$a,null,true,['access_token'=>'primary'],['id'=>'123'],null);
        $oauth->store($user->id,$b,$account->id,false,['access_token'=>'selected'],['id'=>'123'],null);
        $account->oauthTokens()->update(['status'=>'valid']);
        $selected=$account->oauthTokens()->where('vk_application_id',$b->id)->firstOrFail();
        $selected->forceFill(['for_friends'=>true,'status'=>'invalid'])->save();
        $account->update(['friend_token_policy'=>'selected']);
        config(['vk_monitor.enabled'=>true,'vk_monitor.friend_requests_enabled'=>true,'vk_monitor.friend_requests_owner_ids'=>(string)$user->id]);
        Cache::flush(); Http::fake([
            'https://api.vk.com/method/users.get'=>function($request){$this->assertSame('selected',$request['access_token']);return Http::response(['response'=>[['id'=>123]]]);},
            'https://api.vk.com/method/friends.getRequests'=>function($request){$this->assertSame('selected',$request['access_token']);return Http::response(['response'=>['count'=>0,'items'=>[]]]);},
        ]);
        $this->assertFalse(VkFriendRequests::eligible()->whereKey($account->id)->exists());
        $this->assertSame('no_token',app(VkFriendRequests::class)->run($user->id,$account->id));
        Http::assertNothingSent();
        $selected->update(['status'=>'valid','permissions_mask'=>2]);
        $this->assertTrue(VkFriendRequests::eligible()->whereKey($account->id)->exists());
        $this->assertSame('no_requests',app(VkFriendRequests::class)->run($user->id,$account->id));
        Http::assertSentCount(2);
        $account->update(['friend_token_policy'=>'off']);
        $this->assertFalse(VkFriendRequests::eligible()->whereKey($account->id)->exists());
    }
    public function test_backup_preserves_selection_and_source_without_restoring_verified_state(): void
    {
        $user=User::factory()->create(); $app=$this->application($user);
        $account=$user->vkAccounts()->create(['vkid'=>'123','token'=>'legacy']);
        $entry=app(VkManualTokens::class)->add($account,$app->id,null,true);
        $entry->forceFill(['for_friends'=>true,'permissions_mask'=>2,'status'=>'valid'])->save();
        $account->fresh()->update(['friend_token_policy'=>'selected','stats_auto_enabled'=>false]);
        $backup=app(PersonalBackup::class)->snapshot($user,true);
        $new=User::factory()->create(); app(BackupRestore::class)->restore($new,$backup,true);
        $restored=$new->vkAccountTokens()->sole();
        $this->assertSame('legacy',$restored->source); $this->assertTrue($restored->for_friends);
        $this->assertNull($restored->permissions_mask); $this->assertSame('legacy',$restored->access_token);
        $this->assertSame('selected',$new->vkAccounts()->sole()->friend_token_policy);
        $this->assertFalse($new->vkAccounts()->sole()->stats_auto_enabled);
    }
}
