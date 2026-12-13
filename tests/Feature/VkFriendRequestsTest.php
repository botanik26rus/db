<?php

namespace Tests\Feature;

use App\Filament\Resources\VkApplicationResource;
use App\Filament\Resources\VkApplicationResource\Pages\{ListVkApplications, EditVkApplication};
use Filament\Actions\Testing\TestAction;
use App\Jobs\AcceptVkFriendRequest;
use App\Models\{User, VkAccount, VkAccountToken};
use App\Services\Vk\VkFriendRequests;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Cache, Http, Queue};
use Livewire\Livewire;
use Tests\TestCase;

class VkFriendRequestsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key'=>'base64:'.base64_encode(str_repeat('v', 32)), 'vk_monitor.enabled'=>true, 'vk_monitor.friend_requests_enabled'=>true, 'vk_monitor.friend_requests_interval_minutes'=>15]);
        Http::preventStrayRequests();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    private function account(User $owner, string $vkid='123'): VkAccount
    {
        $account = $owner->vkAccounts()->create(['vkid'=>$vkid, 'token'=>'test-legacy-token']);
        $account->forceFill(['token_status'=>'valid','check_token'=>true])->save();
        return $account;
    }

    private function enable(User $owner): void
    {
        config(['vk_monitor.friend_requests_owner_ids'=>(string)$owner->id]);
    }

    private function fakeIncoming(array $users, int $result=2, string $ownerVkId='123'): void
    {
        Http::fake([
            'https://api.vk.com/method/users.get'=>fn ($request) => Http::response(['response'=>isset($request['user_ids']) ? $users : [['id'=>(int)$ownerVkId]]]),
            'https://api.vk.com/method/friends.getRequests'=>fn ($request) => Http::response(['response'=>['count'=>count($users),'items'=>array_column($users,'id')]]),
            'https://api.vk.com/method/friends.add'=>Http::response(['response'=>$result]),
        ]);
    }

    public function test_key_presence_columns_do_not_expose_secret_values(): void
    {
        $owner=User::factory()->create(); $other=User::factory()->create();
        $a=$owner->vkApplications()->create(['name'=>'A','mode'=>'classic','client_id'=>'1','client_secret'=>'test-private-value']);
        $b=$owner->vkApplications()->create(['name'=>'B','mode'=>'classic','client_id'=>'2','service_token'=>'test-service-value']);
        $foreign=$other->vkApplications()->create(['name'=>'Foreign','mode'=>'classic','client_id'=>'3']);
        $this->actingAs($owner);
        Livewire::test(ListVkApplications::class)->assertCanSeeTableRecords([$a,$b])->assertCanNotSeeTableRecords([$foreign])
            ->assertTableColumnStateSet('has_client_secret','Есть',$a)->assertTableColumnStateSet('has_service_token','Нет',$a)
            ->assertTableColumnStateSet('has_client_secret','Нет',$b)->assertTableColumnStateSet('has_service_token','Есть',$b)
            ->assertDontSee('test-private-value')->assertDontSee('test-service-value');
    }

    public function test_saved_keys_are_revealed_only_in_owner_modal_from_list_or_edit(): void
    {
        $owner=User::factory()->create(); $other=User::factory()->create();
        $app=$owner->vkApplications()->create(['name'=>'A','mode'=>'classic','client_id'=>'1','client_secret'=>'synthetic-protected-key','service_token'=>'synthetic-service-key']);
        $foreign=$other->vkApplications()->create(['name'=>'Foreign','mode'=>'classic','client_id'=>'2','client_secret'=>'synthetic-foreign-key']);
        $this->actingAs($owner);
        $this->get(VkApplicationResource::getUrl('edit',['record'=>$foreign],panel:'admin'))->assertNotFound();
        Livewire::test(ListVkApplications::class)->assertDontSee('synthetic-protected-key')->assertDontSee('synthetic-service-key')
            ->assertCanNotSeeTableRecords([$foreign])
            ->mountAction(TestAction::make('revealKeys')->table($app))
            ->assertMountedActionModalSee('synthetic-protected-key')->assertMountedActionModalSee('synthetic-service-key')
            ->assertMountedActionModalSee('Скопировать')->assertDontSee('synthetic-foreign-key');
        Livewire::test(EditVkApplication::class,['record'=>$app->getRouteKey()])
            ->assertDontSee('synthetic-protected-key')->assertDontSee('synthetic-service-key')
            ->mountAction('revealKeys')->assertMountedActionModalSee('synthetic-protected-key')->assertMountedActionModalSee('synthetic-service-key');
        $this->assertSame('synthetic-protected-key',$app->fresh()->client_secret);
        $this->assertNotSame('synthetic-protected-key',$app->getRawOriginal('client_secret'));
    }

    private function fakePhoneError(int $code, string $method='friends.add', ?callable $beforeError=null): void
    {
        $users=[['id'=>201,'blacklisted'=>0,'blacklisted_by_me'=>0,'friend_status'=>2]];
        Http::fake(function ($request) use ($code,$method,$beforeError,$users) {
            if (str_ends_with($request->url(),'/'.$method)) {
                if ($beforeError) $beforeError();
                return Http::response(['error'=>['error_code'=>$code,'error_msg'=>'synthetic-private-error-text']]);
            }
            if (str_ends_with($request->url(),'/users.get')) return Http::response(['response'=>isset($request['user_ids']) ? $users : [['id'=>123]]]);
            if (str_ends_with($request->url(),'/friends.getRequests')) return Http::response(['response'=>['count'=>1,'items'=>[201]]]);
            throw new \LogicException('Unexpected method');
        });
    }

    public function test_missing_phone_clears_only_the_verified_accounts_mobile_flag(): void
    {
        $owner=User::factory()->create(); $this->enable($owner); $account=$this->account($owner);
        $other=$this->account($owner,'456');
        $account->update(['mobile'=>true]); $other->update(['mobile'=>true]);
        $this->fakePhoneError(146);
        (new AcceptVkFriendRequest($owner->id,$account->id))->handle(app(VkFriendRequests::class));
        $this->assertFalse($account->fresh()->mobile); $this->assertTrue($other->fresh()->mobile);
        $this->assertSame('valid',$account->fresh()->token_status);
        $this->assertSame('phone_missing',Cache::get(VkFriendRequests::PAUSE_KEY));
        $this->assertStringStartsWith('Номер телефона не указан (VK 146)',VkFriendRequests::statusLabel($account->fresh()));
        $result=Cache::get(VkFriendRequests::key($owner->id,$account->id).':result');
        $this->assertSame('phone_missing',$result['status']);
        $this->assertStringNotContainsString('synthetic-private-error-text',json_encode($result));
        Http::assertSentCount(4);
        $this->travel(20)->minutes();
        (new AcceptVkFriendRequest($owner->id,$other->id))->handle(app(VkFriendRequests::class));
        Http::assertSentCount(4);
    }

    public function test_phone_validation_required_clears_confirmation_flag_and_stops_before_acceptance(): void
    {
        $owner=User::factory()->create(); $this->enable($owner); $account=$this->account($owner);
        $account->update(['mobile'=>true]);
        $this->fakePhoneError(3301,'friends.getRequests');
        (new AcceptVkFriendRequest($owner->id,$account->id))->handle(app(VkFriendRequests::class));
        $this->assertFalse($account->fresh()->mobile);
        $this->assertSame('phone_validation_required',Cache::get(VkFriendRequests::PAUSE_KEY));
        $this->assertStringStartsWith('Требуется подтверждение телефона (VK 3301)',VkFriendRequests::statusLabel($account->fresh()));
        Http::assertSentCount(2);
    }

    public function test_generic_validation_does_not_change_phone_flag(): void
    {
        $owner=User::factory()->create(); $this->enable($owner); $account=$this->account($owner);
        $account->update(['mobile'=>true]);
        $this->fakePhoneError(17);
        (new AcceptVkFriendRequest($owner->id,$account->id))->handle(app(VkFriendRequests::class));
        $this->assertTrue($account->fresh()->mobile);
        $this->assertSame('vk_17',Cache::get(VkFriendRequests::PAUSE_KEY));
    }

    public function test_phone_error_before_identity_verification_does_not_change_phone_flag(): void
    {
        $owner=User::factory()->create(); $this->enable($owner); $account=$this->account($owner);
        $account->update(['mobile'=>true]);
        $this->fakePhoneError(3301,'users.get');
        (new AcceptVkFriendRequest($owner->id,$account->id))->handle(app(VkFriendRequests::class));
        $this->assertTrue($account->fresh()->mobile);
        $this->assertSame('phone_validation_required',Cache::get(VkFriendRequests::PAUSE_KEY));
        Http::assertSentCount(1);
    }

    public function test_stale_token_cannot_clear_phone_flag(): void
    {
        $owner=User::factory()->create(); $this->enable($owner); $account=$this->account($owner);
        $account->update(['mobile'=>true]);
        $this->fakePhoneError(146,'friends.add',function () use ($account) {
            $account->fresh()->update(['token'=>'new-synthetic-token']);
        });
        (new AcceptVkFriendRequest($owner->id,$account->id))->handle(app(VkFriendRequests::class));
        $this->assertTrue($account->fresh()->mobile);
        $this->assertSame('new-synthetic-token',$account->fresh()->token);
    }

    public function test_phone_error_with_verified_classic_oauth_token_clears_flag(): void
    {
        $owner=User::factory()->create(); $this->enable($owner); $account=$this->account($owner);
        $account->update(['mobile'=>true]);
        $app=$owner->vkApplications()->create(['name'=>'App','mode'=>'classic','client_id'=>'1']);
        (new VkAccountToken)->forceFill(['user_id'=>$owner->id,'vk_account_id'=>$account->id,'vk_application_id'=>$app->id,'auth_mode'=>'classic','access_token'=>'synthetic-oauth-token','status'=>'valid','granted_scope'=>'friends','is_primary'=>true])->save();
        $this->fakePhoneError(3301);
        (new AcceptVkFriendRequest($owner->id,$account->id))->handle(app(VkFriendRequests::class));
        $this->assertFalse($account->fresh()->mobile);
        $this->assertSame('phone_validation_required',Cache::get(VkFriendRequests::PAUSE_KEY));
    }

    public function test_only_one_current_unblocked_incoming_request_is_accepted_and_cooldown_is_enforced(): void
    {
        $owner=User::factory()->create(); $this->enable($owner); $account=$this->account($owner);
        $this->fakeIncoming([
            ['id'=>201,'deactivated'=>'banned','blacklisted'=>0,'blacklisted_by_me'=>0,'friend_status'=>2],
            ['id'=>202,'blacklisted'=>1,'blacklisted_by_me'=>0,'friend_status'=>2],
            ['id'=>203,'blacklisted'=>0,'blacklisted_by_me'=>1,'friend_status'=>2],
            ['id'=>204,'blacklisted'=>0,'friend_status'=>2],
            ['id'=>205,'blacklisted'=>0,'blacklisted_by_me'=>0,'friend_status'=>0],
            ['id'=>206,'blacklisted'=>0,'blacklisted_by_me'=>0,'friend_status'=>2],
            ['id'=>207,'blacklisted'=>0,'blacklisted_by_me'=>0,'friend_status'=>2],
        ]);
        $job=new AcceptVkFriendRequest($owner->id,$account->id);
        $job->handle(app(VkFriendRequests::class));
        Http::assertSentCount(4);
        Http::assertSent(fn ($r) => str_ends_with($r->url(),'/friends.add') && (int)$r['user_id']===206);
        Http::assertSent(fn ($r) => str_ends_with($r->url(),'/friends.getRequests') && (int)$r['out']===0 && (int)$r['need_viewed']===1);
        $this->assertSame('accepted',Cache::get(VkFriendRequests::key($owner->id,$account->id).':result')['status']);
        $this->travel(2)->minutes();
        $job->handle(app(VkFriendRequests::class));
        Http::assertSentCount(4);
    }

    public function test_other_owners_expired_tokens_and_deleted_accounts_do_not_get_processed(): void
    {
        $owner=User::factory()->create(); $other=User::factory()->create(); $this->enable($owner);
        $foreign=$this->account($other,'456'); $deleted=$this->account($owner,'789'); $deleted->delete();
        $expired=$this->account($owner,'123'); $expired->forceFill(['token_status'=>null,'check_token'=>false])->save();
        $app=$owner->vkApplications()->create(['name'=>'App','mode'=>'classic','client_id'=>'1']);
        (new VkAccountToken)->forceFill(['user_id'=>$owner->id,'vk_account_id'=>$expired->id,'vk_application_id'=>$app->id,'auth_mode'=>'classic','access_token'=>'expired','status'=>'valid','expires_at'=>now()->subMinute(),'is_primary'=>true])->save();
        Http::fake(); Queue::fake();
        $this->artisan('vk:friends-dispatch')->assertSuccessful(); Queue::assertNothingPushed();
        foreach ([$foreign,$deleted,$expired] as $account) {
            $this->assertNotSame('accepted',app(VkFriendRequests::class)->run($account->user_id,$account->id));
        }
        Http::assertNothingSent();
    }

    public function test_valid_secondary_classic_token_can_be_used_without_changing_primary(): void
    {
        $owner=User::factory()->create(); $this->enable($owner); $account=$this->account($owner);
        $primaryApp=$owner->vkApplications()->create(['name'=>'Primary','mode'=>'vkid','client_id'=>'1']);
        $app=$owner->vkApplications()->create(['name'=>'Classic','mode'=>'classic','client_id'=>'2']);
        $primary=(new VkAccountToken); $primary->forceFill(['user_id'=>$owner->id,'vk_account_id'=>$account->id,'vk_application_id'=>$primaryApp->id,'auth_mode'=>'vkid','access_token'=>'vkid-test','status'=>'valid','is_primary'=>true])->save();
        (new VkAccountToken)->forceFill(['user_id'=>$owner->id,'vk_account_id'=>$account->id,'vk_application_id'=>$app->id,'auth_mode'=>'classic','access_token'=>'classic-test','status'=>'valid','granted_scope'=>'friends,email'])->save();
        $app->update(['mode'=>'vkid']);
        $this->fakeIncoming([['id'=>201,'blacklisted'=>0,'blacklisted_by_me'=>0,'friend_status'=>2]]);
        $this->assertSame('accepted',app(VkFriendRequests::class)->run($owner->id,$account->id));
        Http::assertSentCount(4);
        foreach (Http::recorded() as [$request]) $this->assertSame('classic-test',$request['access_token']);
        $this->assertSame($primary->id,$account->primaryOauthToken()->id);
    }

    public function test_token_mismatch_stops_before_reading_requests(): void
    {
        $owner=User::factory()->create(); $this->enable($owner); $account=$this->account($owner);
        $this->fakeIncoming([],2,'999');
        $this->assertSame('account_mismatch',app(VkFriendRequests::class)->run($owner->id,$account->id));
        Http::assertSentCount(1);
    }

    public function test_rate_limit_pauses_all_acceptance_and_no_rotation_occurs(): void
    {
        $owner=User::factory()->create(); $this->enable($owner); $a=$this->account($owner); $b=$this->account($owner,'456');
        Http::fake(['https://api.vk.com/method/users.get'=>Http::response(['response'=>[['id'=>123]]]),'https://api.vk.com/method/friends.getRequests'=>Http::response(['error'=>['error_code'=>29]])]);
        (new AcceptVkFriendRequest($owner->id,$a->id))->handle(app(VkFriendRequests::class));
        $this->assertSame('vk_29',Cache::get(VkFriendRequests::PAUSE_KEY));
        $this->travel(20)->minutes();
        (new AcceptVkFriendRequest($owner->id,$b->id))->handle(app(VkFriendRequests::class));
        Http::assertSentCount(2);
    }

    public function test_unexpected_send_result_is_not_counted_as_acceptance(): void
    {
        $owner=User::factory()->create(); $this->enable($owner); $account=$this->account($owner);
        $this->fakeIncoming([['id'=>201,'blacklisted'=>0,'blacklisted_by_me'=>0,'friend_status'=>2]],1);
        (new AcceptVkFriendRequest($owner->id,$account->id))->handle(app(VkFriendRequests::class));
        $this->assertSame('friend_not_approved',Cache::get(VkFriendRequests::PAUSE_KEY));
        Http::assertSentCount(4);
    }

    public function test_scheduler_rotates_due_accounts_and_respects_disabled_configuration(): void
    {
        $owner=User::factory()->create(); $this->enable($owner); $a=$this->account($owner); $b=$this->account($owner,'456');
        Queue::fake();
        config(['vk_monitor.friend_requests_enabled'=>false]);
        $this->artisan('vk:friends-dispatch')->assertSuccessful(); Queue::assertNothingPushed();
        config(['vk_monitor.friend_requests_enabled'=>true]);
        $this->artisan('vk:friends-dispatch')->assertSuccessful();
        Queue::assertPushed(AcceptVkFriendRequest::class,fn ($job)=>$job->accountId===$a->id);
        (new \Illuminate\Bus\UniqueLock(Cache::store()))->release(new AcceptVkFriendRequest($owner->id,$a->id));
        Cache::put(VkFriendRequests::key($owner->id,$a->id).':cooldown',1,900);
        $this->artisan('vk:friends-dispatch')->assertSuccessful();
        Queue::assertPushed(AcceptVkFriendRequest::class,fn ($job)=>$job->accountId===$b->id);
    }
    public function test_friend_request_icons_and_russian_tooltips(): void
    {
        $owner=User::factory()->create(); $this->enable($owner); $a=$this->account($owner); $b=$this->account($owner,'456');
        $key=VkFriendRequests::key($owner->id,$a->id).':result';
        $this->assertSame('waiting',VkFriendRequests::status($a));
        Cache::put($key,['status'=>'accepted'],60);
        $this->assertSame('heroicon-o-check-circle',VkFriendRequests::statusIcon(VkFriendRequests::status($a)));
        $this->assertSame('Заявка принята',VkFriendRequests::statusLabel($a));
        Cache::put($key,['status'=>'vk_7'],60);
        $this->assertSame('danger',VkFriendRequests::statusColor(VkFriendRequests::status($a)));
        $this->assertSame('Недостаточно прав для действия (VK 7)',VkFriendRequests::statusLabel($a));
        Cache::put(VkFriendRequests::PAUSE_KEY,'vk_29',60);
        $this->assertSame('paused',VkFriendRequests::status($b));
        $this->assertStringContainsString('Превышен лимит',VkFriendRequests::statusLabel($b));
        $this->assertSame('vk_7',VkFriendRequests::status($a));
        $this->assertSame('Неизвестная ошибка автоприёма',VkFriendRequests::reasonLabel('secret-like text'));
        $this->assertSame('ВКонтакте отклонил запрос (VK 9876)',VkFriendRequests::reasonLabel('vk_9876'));
    }
}
