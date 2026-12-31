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
        $app->update(['mode'=>'classic']);
        $this->assertSame('vkid',$account->primaryOauthToken()->auth_mode);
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
    public function test_token_relation_manager_uses_relationship_query_and_owner_scope(): void
    {
        $user=User::factory()->create(); $other=User::factory()->create();
        $app=$this->application($user,'111'); $foreignApp=$this->application($other,'222');
        $account=app(VkOAuth::class)->store($user->id,$app,null,true,['access_token'=>'fake'],['id'=>'123'],null);
        $entry=$account->primaryOauthToken();
        $foreign=new VkAccountToken;
        $foreign->forceFill(['user_id'=>$other->id,'vk_account_id'=>$account->id,'vk_application_id'=>$foreignApp->id,'access_token'=>'foreign-secret'])->save();
        $otherAccount=app(VkOAuth::class)->store($user->id,$app,null,true,['access_token'=>'second'],['id'=>'456'],null);
        $this->actingAs($user);
        \Livewire\Livewire::test(\App\Filament\Resources\VkAccountResource\RelationManagers\TokensRelationManager::class,[
            'ownerRecord'=>$account,'pageClass'=>\App\Filament\Resources\VkAccountResource\Pages\EditVkAccount::class,
        ])->assertCanSeeTableRecords([$entry])->assertCanNotSeeTableRecords([$foreign,$otherAccount->primaryOauthToken()]);
    }
    public function test_oauth_forms_use_relative_paths_and_callback_uses_public_https_url(): void
    {
        $user=User::factory()->create(); $app=$this->application($user,'111');
        config(['app.url'=>'https://inventory.example.test']);
        $this->actingAs($user)->get('http://inventory.example.test/oauth/vk/choose')->assertOk()->assertSee('action="/oauth/vk/start"',false);
        $this->get('http://inventory.example.test/oauth/vk/callback')->assertOk()->assertSee('action="/oauth/vk/callback"',false);
        $response=$this->post('http://inventory.example.test/oauth/vk/start',['application'=>$app->id])->assertRedirect();
        parse_str(parse_url($response->headers->get('Location'),PHP_URL_QUERY),$query);
        $this->assertSame('https://inventory.example.test/oauth/vk/callback',$query['redirect_uri']);
        config(['app.url'=>'http://inventory.example.test']);
        $this->app->instance('env','production');
        try {
            $this->withSession(['_token'=>str_repeat('a',40)])->post('http://inventory.example.test/oauth/vk/start',['application'=>$app->id,'_token'=>str_repeat('a',40)])->assertStatus(400);
        } finally {
            $this->app->instance('env','testing');
        }
    }
    public function test_classic_uses_original_callback_and_preserves_state_and_scope(): void
    {
        $user=User::factory()->create(); $app=$this->application($user,'111');
        $app->update(['scope'=>'friends,messages,email']);
        config(['app.url'=>'https://inventory.example.test','vk_monitor.enabled'=>false]);
        $response=$this->actingAs($user)->post(route('vk.oauth.start'),['application'=>$app->id])->assertRedirect();
        $url=$response->headers->get('Location');
        parse_str(parse_url($url,PHP_URL_QUERY),$query);
        $this->assertSame('https://oauth.vk.com/authorize',strtok($url,'?'));
        $this->assertSame('https://inventory.example.test/oauth/vk/callback',$query['redirect_uri']);
        $this->assertSame('popup',$query['display']);
        $this->assertSame('5.199',$query['v']);
        $this->assertSame('friends,messages,email',$query['scope']);
        $this->assertSame('token',$query['response_type']);
        $this->assertSame(session('vk_oauth.state'),$query['state']);
        Http::fake(['https://api.vk.com/method/users.get'=>Http::response(['response'=>[['id'=>123]]])]);
        $this->post(route('vk.oauth.legacy'),['state'=>$query['state'],'access_token'=>'fake-token','user_id'=>'123','scope'=>'friends,email'])->assertRedirect();
        $entry=$user->vkAccountTokens()->sole();
        $this->assertSame('friends,email',$entry->granted_scope);
        $this->assertSame('friends,messages,email',$entry->requested_scope);
        $this->assertSame('classic',$entry->auth_mode);
        $this->post(route('vk.oauth.legacy'),['state'=>$query['state'],'access_token'=>'replay','user_id'=>'123'])->assertRedirect();
        Http::assertSentCount(1);
        $this->assertSame('fake-token',$entry->fresh()->access_token);
    }
    public function test_pkce_extended_scope_is_requested_without_claiming_it_is_granted(): void
    {
        $user=User::factory()->create(); $app=$this->application($user,'111','vkid');
        $app->update(['scope'=>'vkid.personal_info,email friends,wall,messages,phone']);
        $options=VkApplication::scopeOptionsFor('vkid');
        foreach (['vkid.personal_info','email','phone','friends','wall','messages'] as $scope) $this->assertContains($scope,$options);
        config(['app.url'=>'https://inventory.example.test']);
        $url=app(VkOAuth::class)->authorizeUrl($app,'state','verifier');
        parse_str(parse_url($url,PHP_URL_QUERY),$query);
        $this->assertSame('https://id.vk.ru/authorize',strtok($url,'?'));
        $this->assertSame('https://inventory.example.test/oauth/vk/callback',$query['redirect_uri']);
        $this->assertSame('vkid.personal_info email friends wall messages phone',$query['scope']);
        $this->assertSame('code',$query['response_type']);
        $this->assertSame(VkOAuth::challenge('verifier'),$query['code_challenge']);
    }
    public function test_numeric_classic_scope_uses_original_callback(): void
    {
        $app=new VkApplication(['mode'=>'classic','scope'=>'4098','client_id'=>'111','api_version'=>'5.37']);
        config(['app.url'=>'https://inventory.example.test']);
        foreach (['4098','2'] as $scope) {
            $app->scope=$scope;
            parse_str(parse_url(app(VkOAuth::class)->authorizeUrl($app,'state','verifier'),PHP_URL_QUERY),$query);
            $this->assertSame($scope,$query['scope']);
            $this->assertSame('https://inventory.example.test/oauth/vk/callback',$query['redirect_uri']);
        }
    }
    public function test_backup_round_trip_encrypts_secrets_and_v5_restores(): void
    {
        $user=User::factory()->create();$app=$this->application($user,'111');app(VkOAuth::class)->store($user->id,$app,null,true,['access_token'=>'fake','expires_in'=>0],['id'=>'123'],null);
        $snapshot=app(PersonalBackup::class);$restore=app(BackupRestore::class);$plain=$snapshot->snapshot($user,false);$full=$snapshot->snapshot($user,true);
        $this->assertSame(18,$full['version']);$this->assertArrayNotHasKey('access_token',$plain['tables']['vk_account_tokens'][0]);$this->assertSame('fake',$full['tables']['vk_account_tokens'][0]['access_token']);
        $target=User::factory()->create();$restore->restore($target,$full,true);$entry=$target->vkAccountTokens()->sole();$this->assertSame('fake',$entry->access_token);$this->assertNotSame($user->vkAccountTokens()->sole()->getRawOriginal('access_token'),$entry->getRawOriginal('access_token'));$this->assertNull($entry->checked_at);
        $empty=User::factory()->create();$restore->restore($empty,$plain,false);$this->assertNull($empty->vkAccountTokens()->sole()->access_token);$this->assertNull($empty->vkAccountTokens()->sole()->is_primary);
        $legacy=$plain;$legacy['version']=5; $legacy=$this->withoutTelegramAndHestia($legacy);
        $legacy = $this->withoutBrowserFields($legacy);foreach(BackupSchema::VK_TASK_DEFAULTS as $table=>$defaults) foreach($legacy['tables'][$table] as &$row) { $row=array_diff_key($row,$defaults); unset($row); }foreach(BackupSchema::OAUTH_TABLES as $table)unset($legacy['tables'][$table]);$old=User::factory()->create();$restore->restore($old,$legacy,false);$this->assertSame(1,$old->vkAccounts()->count());$this->assertSame(0,$old->vkApplications()->count());
    }
    public function test_v6_backup_restores_auth_mode_without_guessing_requested_scope(): void
    {
        $user=User::factory()->create(); $app=$this->application($user,'111','vkid');
        app(VkOAuth::class)->store($user->id,$app,null,true,['access_token'=>'fake'],['id'=>'123'],'device');
        $full=app(PersonalBackup::class)->snapshot($user,true);
        $this->assertSame('vkid',$full['tables']['vk_account_tokens'][0]['auth_mode']);
        $full['version']=6; $full=$this->withoutTelegramAndHestia($full);
        $full = $this->withoutBrowserFields($full);
        foreach(BackupSchema::VK_TASK_DEFAULTS as $table=>$defaults) { foreach($full['tables'][$table] as &$row) $row=array_diff_key($row,$defaults); unset($row); }
        unset($full['tables']['vk_account_tokens'][0]['auth_mode'],$full['tables']['vk_account_tokens'][0]['requested_scope']);
        $target=User::factory()->create(); app(BackupRestore::class)->restore($target,$full,true);
        $entry=$target->vkAccountTokens()->sole();
        $this->assertSame('vkid',$entry->auth_mode); $this->assertNull($entry->requested_scope);
    }
    public function test_changing_application_mode_preserves_token_and_scope(): void
    {
        $user=User::factory()->create(); $app=$this->application($user,'111');
        $app->update(['scope'=>'friends,wall,email']);
        $account=app(VkOAuth::class)->store($user->id,$app,null,true,['access_token'=>'original','scope'=>'friends,email'],['id'=>'123'],null);
        $entry=$account->primaryOauthToken();
        \Filament\Facades\Filament::setCurrentPanel(\Filament\Facades\Filament::getPanel('admin'));
        $this->actingAs($user);
        \Livewire\Livewire::test(\App\Filament\Resources\VkApplicationResource\Pages\EditVkApplication::class,['record'=>$app->getRouteKey()])
            ->fillForm(['mode'=>'vkid','scope'=>'vkid.personal_info friends wall email'])->call('save')->assertHasNoFormErrors();
        $this->assertSame('vkid',$app->fresh()->mode);
        $this->assertSame('classic',$entry->fresh()->auth_mode);
        $this->assertSame('friends,wall,email',$entry->fresh()->requested_scope);
        $this->assertSame('friends,email',$entry->fresh()->granted_scope);
        $this->assertSame('original',$entry->fresh()->access_token);
        Http::fake(['https://api.vk.com/method/users.get'=>Http::response(['response'=>[['id'=>123]]])]);
        app(VkMonitor::class)->checkEntry($entry->fresh());
        $this->assertSame('valid',$entry->fresh()->status);
        Http::assertSentCount(1);
    }
}
