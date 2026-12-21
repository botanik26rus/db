<?php

namespace Tests\Feature;

use App\Models\{OkAccountToken, User};
use App\Services\Ok\{OkApi, OkOAuth, OkTokenException};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Cache, Http};
use Tests\TestCase;

class OkOAuthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key'=>'base64:'.base64_encode(str_repeat('b',32)), 'app.url'=>'https://inventory.example.test']);
    }

    private function fixture(): array
    {
        $owner=User::factory()->create();
        $account=$owner->okAccounts()->create(['okid'=>'123456789','username'=>'Synthetic']);
        $app=$owner->okApplications()->create(['name'=>'Application','client_id'=>'567','application_key'=>'public','client_secret'=>'synthetic-secret','scope'=>'VALUABLE_ACCESS, LONG_ACCESS_TOKEN']);
        $token=$owner->okAccountTokens()->create(['ok_account_id'=>$account->id,'ok_application_id'=>$app->id,'access_token'=>'old-token','refresh_token'=>'old-refresh','session_secret_key'=>'old-session']);
        return [$owner,$account,$app,$token];
    }

    public function test_oauth_start_and_callback_save_separate_verified_token_once(): void
    {
        [$owner,$account,$app,$original]=$this->fixture();
        $this->actingAs($owner);
        Http::preventStrayRequests();
        Http::fake([
            'https://api.ok.ru/oauth/token.do'=>Http::response(['access_token'=>'new-token','refresh_token'=>'new-refresh','expires_in'=>'2592000']),
            'https://api.ok.ru/fb.do'=>Http::response('"123456789"',200,['Content-Type'=>'application/json']),
        ]);
        $choose=$this->get(route('ok.oauth.choose',['account'=>$account->id,'application'=>$app->id]));
        $choose->assertOk()->assertSee('Авторизоваться в Одноклассниках')->assertDontSee('synthetic-secret');

        $response=$this->post(route('ok.oauth.start'),['account'=>$account->id,'application'=>$app->id]);
        $response->assertRedirect();
        $location=$response->headers->get('Location');
        $this->assertStringStartsWith('https://connect.ok.ru/oauth/authorize?',$location);
        parse_str(parse_url($location,PHP_URL_QUERY),$query);
        $this->assertSame('code',$query['response_type']);
        $this->assertSame(OkOAuth::callback(),$query['redirect_uri']);
        $this->assertSame('VALUABLE_ACCESS;LONG_ACCESS_TOKEN',$query['scope']);
        $this->assertArrayNotHasKey('client_secret',$query);
        $this->assertNotEmpty($query['state']);
        Http::assertNothingSent();

        // A forged callback must not consume the real pending state or contact the provider.
        $this->get(route('ok.oauth.callback',['state'=>'wrong','code'=>'forged']))->assertRedirect();
        Http::assertNothingSent();
        $this->get(route('ok.oauth.callback',['state'=>$query['state'],'code'=>'synthetic-code']))->assertRedirect();

        $new=$account->tokens()->whereKeyNot($original->id)->sole();
        $this->assertSame('new-token',$new->access_token);
        $this->assertSame('new-refresh',$new->refresh_token);
        $this->assertSame('oauth',$new->source);
        $this->assertSame('valid',$new->status);
        $this->assertNull($new->is_primary);
        $this->assertNotNull($new->expires_at);
        $this->assertSame('old-token',$original->fresh()->access_token);
        $this->assertNotSame('new-token',$new->getRawOriginal('access_token'));
        Http::assertSent(fn($request)=>$request->url()==='https://api.ok.ru/oauth/token.do'
            && $request->method()==='POST' && $request['grant_type']==='authorization_code'
            && $request['client_secret']==='synthetic-secret' && $request['redirect_uri']===OkOAuth::callback());
        Http::assertSent(fn($request)=>$request->url()==='https://api.ok.ru/fb.do'
            && $request['method']==='users.getLoggedInUser' && $request['sig']===OkApi::signature($request->data(),md5('new-tokensynthetic-secret')));
        $this->get(route('ok.oauth.callback',['state'=>$query['state'],'code'=>'synthetic-code']))->assertRedirect();
        Http::assertSentCount(2);
        $this->assertSame(2,$account->tokens()->count());
        // OAuth source and secrets are already covered by portable backup v13.
        $backup=app(\App\Services\Backups\PersonalBackup::class)->snapshot($owner,true);
        $target=User::factory()->create();
        app(\App\Services\Backups\BackupRestore::class)->restore($target,$backup,true);
        $restored=$target->okAccountTokens()->where('source','oauth')->sole();
        $this->assertSame('new-token',$restored->access_token);
        $this->assertNull($restored->status);
    }

    public function test_wrong_identity_or_foreign_context_cannot_store_oauth_token(): void
    {
        [$owner,$account,$app,$token]=$this->fixture();
        [$other,$foreignAccount,$foreignApp]=$this->fixture();
        $this->actingAs($owner);
        Http::fake([
            'https://api.ok.ru/oauth/token.do'=>Http::response(['access_token'=>'unexpected-token']),
            'https://api.ok.ru/fb.do'=>Http::response('"987654321"',200,['Content-Type'=>'application/json']),
        ]);
        $this->get(route('ok.oauth.choose',['account'=>$foreignAccount->id]))->assertNotFound();
        $this->post(route('ok.oauth.start'),['account'=>$account->id,'application'=>$foreignApp->id])->assertNotFound();
        Http::assertNothingSent();
        try {
            app(OkOAuth::class)->obtain($owner->id,$account->id,$app->id,$account->okid,OkOAuth::fingerprint($app),'synthetic-code');
            $this->fail('A wrong identity must not be stored.');
        } catch (OkTokenException $error) {
            $this->assertSame('identity_mismatch',$error->reason);
        }
        $this->assertSame(1,$account->tokens()->count());
        $this->assertSame('old-token',$token->fresh()->access_token);
        Http::assertSentCount(2);
    }

    public function test_refresh_is_atomic_locally_and_preserves_primary_on_verified_exchange(): void
    {
        [$owner,$account,$app,$token]=$this->fixture();
        $token->forceFill(['is_primary'=>true])->save();
        Http::preventStrayRequests();
        Http::fake([
            'https://api.ok.ru/oauth/token.do'=>Http::sequence()
                ->push(['error'=>'invalid_grant'],400)
                ->push(['access_token'=>'wrong-token','refresh_token'=>'wrong-refresh','expires_in'=>1800])
                ->push(['access_token'=>'renewed-token','refresh_token'=>'rotated-refresh','expires_in'=>1800]),
            'https://api.ok.ru/fb.do'=>Http::sequence()
                ->push('"999"',200,['Content-Type'=>'application/json'])
                ->push('"123456789"',200,['Content-Type'=>'application/json']),
        ]);
        $service=app(OkOAuth::class);
        foreach (['invalid_grant','identity_mismatch'] as $reason) {
            try {
                $service->refresh($owner->id,$token->id);
                $this->fail('The failed exchange must not update the local token.');
            } catch (OkTokenException $error) {
                $this->assertSame($reason,$error->reason);
            }
            $this->assertSame('old-token',$token->fresh()->access_token);
            $this->assertSame('old-refresh',$token->fresh()->refresh_token);
            $this->assertTrue($token->fresh()->is_primary);
        }
        $service->refresh($owner->id,$token->id);
        $token->refresh();
        $this->assertSame('renewed-token',$token->access_token);
        $this->assertSame('rotated-refresh',$token->refresh_token);
        $this->assertNull($token->session_secret_key);
        $this->assertSame('valid',$token->status);
        $this->assertTrue($token->is_primary);
        $this->assertNotNull($token->expires_at);
        $this->assertSame(1,$account->tokens()->count());
        Http::assertSent(fn($request)=>$request->url()==='https://api.ok.ru/oauth/token.do'
            && $request['grant_type']==='refresh_token' && $request['refresh_token']==='old-refresh');
        Http::assertSentCount(5);
    }

    public function test_long_session_extension_requires_confirmed_permission_and_updates_expiry_only_on_success(): void
    {
        [$owner,$account,$app,$token]=$this->fixture();
        $token->update(['expires_at'=>now()->addHour()]);
        $originalExpiry=$token->fresh()->expires_at->timestamp;
        $permission=false;
        Http::preventStrayRequests();
        Http::fake(['https://api.ok.ru/fb.do'=>function($request) use (&$permission) {
            return match ($request['method']) {
                'users.getLoggedInUser'=>Http::response('"123456789"',200,['Content-Type'=>'application/json']),
                'users.hasAppPermission'=>Http::response($permission?'true':'false',200,['Content-Type'=>'application/json']),
                'auth.touchSession'=>Http::response('true',200,['Content-Type'=>'application/json']),
            };
        }]);
        try {
            app(OkOAuth::class)->extend($owner->id,$token->id);
            $this->fail('Permission must be confirmed.');
        } catch (OkTokenException $error) {
            $this->assertSame('no_long_permission',$error->reason);
        }
        $this->assertSame($originalExpiry,$token->fresh()->expires_at->timestamp);
        Http::assertNotSent(fn($request)=>$request['method']==='auth.touchSession');
        $permission=true;
        $this->freezeTime(function() use ($owner,$token) {
            app(OkOAuth::class)->extend($owner->id,$token->id);
            $this->assertSame(now()->addDays(30)->timestamp,$token->fresh()->expires_at->timestamp);
        });
        $this->assertSame('old-token',$token->fresh()->access_token);
        $this->assertSame('old-session',$token->fresh()->session_secret_key);
        $this->assertSame('valid',$token->fresh()->status);
        Http::assertSent(fn($request)=>$request['method']==='users.hasAppPermission' && $request['ext_perm']==='LONG_ACCESS_TOKEN');
        Http::assertSentCount(5);
    }
}
