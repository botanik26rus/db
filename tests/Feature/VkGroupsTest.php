<?php

namespace Tests\Feature;

use App\Filament\Resources\VkAccountResource;
use App\Filament\Resources\VkAccountResource\Pages\EditVkAccount;
use App\Filament\Resources\VkAccountResource\RelationManagers\GroupsRelationManager;
use App\Filament\Support\InventoryCounts;
use App\Models\{User, VkAccount, VkAccountGroup};
use App\Services\Backups\{BackupRestore, PersonalBackup};
use App\Services\Vk\{VkApiException, VkGroups, VkOAuth};
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Gate, Http};
use Livewire\Livewire;
use Tests\TestCase;

class VkGroupsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key'=>'base64:'.base64_encode(str_repeat('g',32))]);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Http::preventStrayRequests();
    }

    private function account(User $owner, string $vkid = '123'): VkAccount
    {
        return $owner->vkAccounts()->create(['vkid'=>$vkid, 'token'=>'synthetic-legacy']);
    }

    private function stored(VkAccount $account, int $id, string $name = 'Старая группа'): VkAccountGroup
    {
        $group = new VkAccountGroup;
        $group->forceFill(['user_id'=>$account->user_id, 'vk_account_id'=>$account->id, 'vk_group_id'=>$id,'name'=>$name,'group_type'=>'group','group_role'=>'member'])->save();
        $account->forceFill(['groups_synced_at'=>now()->subDay()])->save();
        return $group;
    }

    private function profile(): array { return ['response'=>[['id'=>123]]]; }

    public function test_paged_refresh_is_read_only_normalizes_roles_and_replaces_last_snapshot(): void
    {
        $owner = User::factory()->create(); $account = $this->account($owner);
        $this->stored($account,9999);
        $other = $this->account($owner,'456'); $untouched = $this->stored($other,9999);
        $first = [];
        for ($i=1;$i<=1000;$i++) $first[] = ['id'=>$i,'name'=>'Группа '.$i,'type'=>'group','is_admin'=>0,'is_member'=>1,'is_closed'=>0,'members_count'=>0];
        $first[0] = ['id'=>1,'name'=>'Публичная страница','screen_name'=>'example.public','type'=>'page','admin_level'=>3,'is_admin'=>1,'is_closed'=>1,'members_count'=>12345,'activity'=>'Наука','verified'=>1];
        $first[1]['admin_level'] = 1; $first[2]['admin_level'] = 2;
        Http::fake([
            'https://api.vk.com/method/users.get'=>Http::response($this->profile()),
            'https://api.vk.com/method/groups.get'=>function ($request) use ($first) {
                $this->assertSame('synthetic-legacy',$request['access_token']);
                if (($request->data()['filter'] ?? null) === 'moder') return Http::response(['error'=>['error_code'=>7]]);
                $this->assertSame(1,(int)$request['extended']);
                $this->assertStringContainsString('members_count',$request['fields']);
                $this->assertArrayNotHasKey('user_id',$request->data());
                return Http::response(['response'=>['count'=>1001,'items'=>(int)$request['offset']===0 ? $first : [['id'=>1001,'name'=>'Недоступны дополнительные поля','type'=>'event']]]]);
            },
        ]);
        $this->assertSame(1001,app(VkGroups::class)->refresh($owner,$account->id,'legacy'));
        $this->assertSame(1001,$account->groups()->count());
        $this->assertDatabaseMissing('vk_account_groups',['vk_account_id'=>$account->id,'vk_group_id'=>9999]);
        $this->assertDatabaseHas('vk_account_groups',['id'=>$untouched->id]);
        $group=$account->groups()->where('vk_group_id',1)->sole();
        $this->assertSame('administrator',$group->group_role);
        $this->assertSame(12345,$group->members_count);
        $this->assertSame('closed',$group->visibility);
        $this->assertSame('https://vk.com/public1',$group->groupUrl());
        $this->assertTrue($group->verified);
        $this->assertSame('moderator',$account->groups()->where('vk_group_id',2)->sole()->group_role);
        $this->assertSame('editor',$account->groups()->where('vk_group_id',3)->sole()->group_role);
        $this->assertSame(0,$account->groups()->where('vk_group_id',4)->sole()->members_count);
        $this->assertSame('member',$account->groups()->where('vk_group_id',4)->sole()->group_role);
        $this->assertNull($account->groups()->where('vk_group_id',1001)->sole()->members_count);
        $this->assertNull($account->groups()->where('vk_group_id',1001)->sole()->group_role);
        $this->assertNotNull($account->fresh()->groups_synced_at);
        Http::assertSentCount(4);
        Http::assertNotSent(fn($request)=>!in_array($request->url(),['https://api.vk.com/method/users.get','https://api.vk.com/method/groups.get'],true));
    }

    public function test_roles_are_resolved_via_documented_filters_when_extended_response_omits_them(): void
    {
        $owner=User::factory()->create(); $account=$this->account($owner);
        $filters=[];
        Http::fake([
            'https://api.vk.com/method/users.get'=>Http::response($this->profile()),
            'https://api.vk.com/method/groups.get'=>function ($request) use (&$filters) {
                $this->assertSame('synthetic-legacy',$request['access_token']);
                $filter=$request->data()['filter'] ?? null;
                $filters[]=$filter;
                if ($filter === null) {
                    $this->assertSame(1,(int)$request['extended']);
                    $items=array_map(fn ($id)=>['id'=>$id,'name'=>'Group '.$id], [11,22,33,44]);
                } else {
                    $this->assertSame(0,(int)$request['extended']);
                    $this->assertArrayNotHasKey('fields',$request->data());
                    $items=match ($filter) { 'moder'=>[22,33,44], 'editor'=>[33,44], 'admin'=>[44] };
                }
                return Http::response(['response'=>['count'=>count($items),'items'=>$items]]);
            },
        ]);
        $this->assertSame(4,app(VkGroups::class)->refresh($owner,$account->id,'legacy'));
        $this->assertSame([null,'moder','editor','admin'],$filters);
        $roles=$account->groups()->pluck('group_role','vk_group_id')->all();
        $this->assertSame('member',$roles[11]);
        $this->assertSame('moderator',$roles[22]);
        $this->assertSame('editor',$roles[33]);
        $this->assertSame('administrator',$roles[44]);
        Http::assertSentCount(5);
    }

    public function test_empty_moder_filter_confirms_membership_without_extra_queries(): void
    {
        $owner=User::factory()->create(); $account=$this->account($owner);
        Http::fake([
            'https://api.vk.com/method/users.get'=>Http::response($this->profile()),
            'https://api.vk.com/method/groups.get'=>Http::sequence()
                ->push(['response'=>['count'=>1,'items'=>[['id'=>12,'name'=>'Member only']]]])
                ->push(['response'=>['count'=>0,'items'=>[]]]),
        ]);
        $this->assertSame(1,app(VkGroups::class)->refresh($owner,$account->id,'legacy'));
        $this->assertSame('member',$account->groups()->sole()->group_role);
        Http::assertSentCount(3);
    }

    public function test_role_filter_failure_keeps_groups_and_only_supported_role_evidence(): void
    {
        $owner=User::factory()->create(); $account=$this->account($owner);
        Http::fake([
            'https://api.vk.com/method/users.get'=>Http::response($this->profile()),
            'https://api.vk.com/method/groups.get'=>Http::sequence()
                ->push(['response'=>['count'=>2,'items'=>[['id'=>12,'name'=>'One'],['id'=>13,'name'=>'Two']]]])
                ->push(['response'=>['count'=>1,'items'=>[13]]])
                ->push(['error'=>['error_code'=>7]]),
        ]);
        $this->assertSame(2,app(VkGroups::class)->refresh($owner,$account->id,'legacy'));
        $roles=$account->groups()->pluck('group_role','vk_group_id')->all();
        $this->assertSame('member',$roles[12]);
        $this->assertSame('manager',$roles[13]);
        Http::assertSentCount(4);
    }

    public function test_incomplete_or_conflicting_moder_filter_does_not_invent_membership_roles(): void
    {
        $owner=User::factory()->create(); $account=$this->account($owner);
        $base=['response'=>['count'=>2,'items'=>[['id'=>12,'name'=>'Admin','admin_level'=>3],['id'=>13,'name'=>'Unknown']]]];
        Http::fake([
            'https://api.vk.com/method/users.get'=>Http::response($this->profile()),
            'https://api.vk.com/method/groups.get'=>Http::sequence()
                ->push($base)->push(['response'=>['count'=>0,'items'=>[]]])
                ->push($base)->push(['response'=>['count'=>2,'items'=>[12]]])->push(['response'=>['count'=>2,'items'=>[]]]),
        ]);
        foreach ([1,2] as $_) {
            $this->assertSame(2,app(VkGroups::class)->refresh($owner,$account->id,'legacy'));
            $roles=$account->groups()->pluck('group_role','vk_group_id')->all();
            $this->assertSame('administrator',$roles[12]);
            $this->assertNull($roles[13]);
        }
        Http::assertSentCount(7);
    }

    public function test_selected_token_must_belong_to_account_and_no_fallback_on_error(): void
    {
        $owner=User::factory()->create(); $account=$this->account($owner);
        $old=$this->stored($account,77); $before=$account->fresh()->groups_synced_at;
        $app=$owner->vkApplications()->create(['name'=>'Тест','client_id'=>'333','mode'=>'classic','api_version'=>'5.199']);
        $oauth=app(VkOAuth::class);
        $oauth->store($owner->id,$app,$account->id,true,['access_token'=>'selected-token'],['id'=>'123'],null);
        $other=$oauth->store($owner->id,$app,null,true,['access_token'=>'wrong-account'],['id'=>'321'],null);
        $selected=$account->primaryOauthToken();
        $service=app(VkGroups::class);
        try { $service->refresh($owner,$account->id,(string)$other->primaryOauthToken()->id); $this->fail('Accepted token belonging to another account'); }
        catch (VkApiException $error) { $this->assertSame('no_groups_token',$error->reason); }
        Http::assertNothingSent();
        Http::fake([
            'https://api.vk.com/method/users.get'=>Http::response($this->profile()),
            'https://api.vk.com/method/groups.get'=>function ($request) {
                $this->assertSame('selected-token',$request['access_token']);
                return Http::response(['error'=>['error_code'=>7,'error_msg'=>'synthetic-sensitive-error']]);
            },
        ]);
        try { $service->refresh($owner,$account->id,(string)$selected->id); $this->fail('Expected VK access error'); }
        catch (VkApiException $error) { $this->assertSame('vk_7',$error->reason); $this->assertStringNotContainsString('synthetic-sensitive-error',$error->getMessage()); }
        $this->assertSame($old->id,$account->groups()->sole()->id);
        $this->assertEquals($before,$account->fresh()->groups_synced_at);
        Http::assertSentCount(2);
    }

    public function test_partial_output_and_account_mismatch_do_not_replace_snapshot(): void
    {
        $owner=User::factory()->create(); $account=$this->account($owner); $old=$this->stored($account,77);
        Http::fake([
            'https://api.vk.com/method/users.get'=>Http::sequence()->push($this->profile())->push(['response'=>[['id'=>987]]]),
            'https://api.vk.com/method/groups.get'=>Http::sequence()->push(['response'=>['count'=>2,'items'=>[['id'=>1,'name'=>'One']]]])->push(['response'=>['count'=>2,'items'=>[]]])->push(['response'=>['count'=>2,'items'=>[]]]),
        ]);
        $service=app(VkGroups::class);
        foreach (['unexpected_groups','account_mismatch'] as $reason) {
            try { $service->refresh($owner,$account->id,'legacy'); $this->fail('Expected failure'); }
            catch (VkApiException $error) { $this->assertSame($reason,$error->reason); }
            $this->assertSame($old->id,$account->groups()->sole()->id);
        }
        Http::assertSentCount(5);
    }

    public function test_first_load_recovers_from_duplicate_expanded_groups_and_verifies_duplicate_ids(): void
    {
        $owner=User::factory()->create(); $account=$this->account($owner);
        Http::fake([
            'https://api.vk.com/method/users.get'=>Http::response($this->profile()),
            'https://api.vk.com/method/groups.get'=>function ($request) {
                $this->assertSame('synthetic-legacy',$request['access_token']);
                if (($request->data()['filter'] ?? null) === 'moder') return Http::response(['response'=>['count'=>0,'items'=>[]]]);
                $this->assertSame(0,(int)$request['offset']);
                $items=(int)$request['extended'] === 1
                    ? [['id'=>11,'name'=>'One'],['id'=>11,'name'=>'One'],['id'=>22,'name'=>'Two']]
                    : [11,11,22];
                return Http::response(['response'=>['count'=>3,'items'=>$items]]);
            },
            'https://api.vk.com/method/groups.getById'=>function ($request) {
                $this->assertSame('11,22',$request['group_ids']);
                $this->assertSame('synthetic-legacy',$request['access_token']);
                return Http::response(['response'=>['groups'=>[
                    ['id'=>11,'name'=>'One','members_count'=>125], ['id'=>22,'name'=>'Two','members_count'=>10],
                ]]]);
            },
        ]);
        $this->assertSame(2,app(VkGroups::class)->refresh($owner,$account->id,'legacy'));
        $this->assertSame(125,$account->groups()->where('vk_group_id',11)->sole()->members_count);
        $this->assertSame('member',$account->groups()->where('vk_group_id',22)->sole()->group_role);
        $this->assertNotNull($account->fresh()->groups_synced_at);
        Http::assertSentCount(6);
        Http::assertNotSent(fn($request)=>!in_array($request->url(),['https://api.vk.com/method/users.get','https://api.vk.com/method/groups.get','https://api.vk.com/method/groups.getById'],true));
    }

    public function test_changed_expanded_count_recovers_and_keeps_confirmed_id_without_details(): void
    {
        $owner=User::factory()->create(); $account=$this->account($owner); $this->stored($account,99);
        Http::fake([
            'https://api.vk.com/method/users.get'=>Http::response($this->profile()),
            'https://api.vk.com/method/groups.get'=>Http::sequence()
                ->push(['response'=>['count'=>2,'items'=>[['id'=>1,'name'=>'One']]]])
                ->push(['response'=>['count'=>3,'items'=>[['id'=>2,'name'=>'Two']]]])
                ->push(['response'=>['count'=>2,'items'=>[1,2]]])
                ->push(['response'=>['count'=>0,'items'=>[]]]),
            'https://api.vk.com/method/groups.getById'=>Http::response(['response'=>[['id'=>1,'name'=>'One','members_count'=>42]]]),
        ]);
        $this->assertSame(2,app(VkGroups::class)->refresh($owner,$account->id,'legacy'));
        $missing=$account->groups()->where('vk_group_id',2)->sole();
        $this->assertStringContainsString('название недоступно',$missing->name);
        $this->assertNull($missing->members_count);
        $this->assertDatabaseMissing('vk_account_groups',['vk_account_id'=>$account->id,'vk_group_id'=>99]);
        Http::assertSentCount(6);
    }

    public function test_inconsistent_id_verification_does_not_destroy_old_snapshot(): void
    {
        $owner=User::factory()->create(); $account=$this->account($owner); $old=$this->stored($account,99);
        Http::fake([
            'https://api.vk.com/method/users.get'=>Http::response($this->profile()),
            'https://api.vk.com/method/groups.get'=>Http::sequence()
                ->push(['response'=>['count'=>2,'items'=>[['id'=>1,'name'=>'One'],['id'=>1,'name'=>'One']]]])
                ->push(['response'=>['count'=>3,'items'=>[1,1,2]]])
                ->push(['response'=>['count'=>3,'items'=>[1,1,3]]]),
        ]);
        try { app(VkGroups::class)->refresh($owner,$account->id,'legacy'); $this->fail('Expected inconsistent snapshot'); }
        catch (VkApiException $error) { $this->assertSame('groups_changed',$error->reason); }
        $this->assertSame($old->id,$account->groups()->sole()->id);
        Http::assertSentCount(4);
    }

    public function test_changed_token_during_request_keeps_previous_groups(): void
    {
        $owner=User::factory()->create(); $account=$this->account($owner); $old=$this->stored($account,77);
        Http::fake([
            'https://api.vk.com/method/users.get'=>Http::response($this->profile()),
            'https://api.vk.com/method/groups.get'=>function () use ($account) {
                $account->fresh()->update(['token'=>'synthetic-changed']);
                return Http::response(['response'=>['count'=>1,'items'=>[['id'=>1,'name'=>'New']]]]);
            },
        ]);
        try { app(VkGroups::class)->refresh($owner,$account->id,'legacy'); $this->fail('Stale credential accepted'); }
        catch (VkApiException $error) { $this->assertSame('changed',$error->reason); }
        $this->assertSame($old->id,$account->groups()->sole()->id);
    }

    public function test_empty_list_is_valid_and_vk_identity_change_clears_groups(): void
    {
        $owner=User::factory()->create(); $account=$this->account($owner); $this->stored($account,78);
        Http::fake(['https://api.vk.com/method/users.get'=>Http::response($this->profile()),'https://api.vk.com/method/groups.get'=>Http::response(['response'=>['count'=>0,'items'=>[]]])]);
        $this->assertSame(0,app(VkGroups::class)->refresh($owner,$account->id,'legacy'));
        $this->assertSame(0,$account->groups()->count()); $this->assertNotNull($account->fresh()->groups_synced_at);
        $this->stored($account,79);
        $account->refresh()->update(['vkid'=>'999']);
        $this->assertSame(0,$account->groups()->count()); $this->assertNull($account->fresh()->groups_synced_at);
    }

    public function test_relation_tab_read_only_and_owner_scoped_including_super_admin(): void
    {
        $owner=User::factory()->create(); $owner->forceFill(['is_super_admin'=>true])->save();
        $foreign=User::factory()->create();
        $account=$this->account($owner); $own=$this->stored($account,56,'Моя группа');
        $other=$this->stored($this->account($owner,'456'),56,'Другой аккаунт');
        $alienAccount=$this->account($foreign); $alien=$this->stored($alienAccount,56,'Чужая группа');
        $this->actingAs($owner);
        $this->assertContains(GroupsRelationManager::class,VkAccountResource::getRelations());
        $page=Livewire::test(GroupsRelationManager::class,['ownerRecord'=>$account,'pageClass'=>EditVkAccount::class])
            ->assertCanSeeTableRecords([$own])->assertCanNotSeeTableRecords([$other,$alien])
            ->assertSee('Обновить группы')->assertSee('https://vk.com/club56');
        $this->assertSame([], $page->instance()->getTable()->getRecordActions());
        $this->assertFalse(Gate::forUser($owner)->allows('update',$own));
        $this->assertFalse(Gate::forUser($owner)->allows('view',$alien));
        $this->assertSame(2,InventoryCounts::forUser($owner)['vk_account_groups']['count']);
        Http::fake(['https://api.vk.com/method/users.get'=>Http::response($this->profile()),'https://api.vk.com/method/groups.get'=>Http::response(['response'=>['count'=>1,'items'=>[['id'=>99,'name'=>'Новая группа','type'=>'group']]]])]);
        $page->callAction(TestAction::make('refreshGroups')->table(),data:['token'=>'legacy'])->assertHasNoActionErrors();
        $this->assertSame(99,$account->groups()->sole()->vk_group_id);
        $this->expectException(ModelNotFoundException::class);
        app(VkGroups::class)->refresh($owner,$alienAccount->id,'legacy');
    }

    public function test_backup_round_trip_and_v10_upgrade(): void
    {
        $owner=User::factory()->create(); $account=$this->account($owner); $own=$this->stored($account,44);
        $foreign=User::factory()->create(); $this->stored($this->account($foreign),55);
        $account->delete(); // Backup also preserves groups of soft-deleted accounts.
        $data=app(PersonalBackup::class)->snapshot($owner,false);
        $this->assertSame(14,$data['version']); $this->assertCount(1,$data['tables']['vk_account_groups']);
        $this->assertArrayNotHasKey('token',$data['tables']['vk_accounts'][0]);
        $target=User::factory()->create(); app(BackupRestore::class)->restore($target,$data,false);
        $restored=$target->vkAccounts()->withTrashed()->sole(); $row=$restored->groups()->sole();
        $this->assertSame($target->id,$row->user_id); $this->assertSame($restored->id,$row->vk_account_id);
        $this->assertSame(44,$row->vk_group_id); $this->assertNotSame($own->id,$row->id);
        $this->assertNotNull($restored->groups_synced_at);
        $restored->forceDelete(); $this->assertDatabaseMissing('vk_account_groups',['id'=>$row->id]);
        $data['version']=10; unset($data['tables']['hestia_connections']); foreach (\App\Services\Backups\BackupSchema::OK_TABLES as $table) unset($data['tables'][$table]); unset($data['tables']['vk_account_groups'],$data['tables']['vk_accounts'][0]['groups_synced_at'],$data['tables']['vk_accounts'][0]['phone_number_id']);
        $oldTarget=User::factory()->create(); app(BackupRestore::class)->restore($oldTarget,$data,false);
        $old=$oldTarget->vkAccounts()->withTrashed()->sole();
        $this->assertNull($old->groups_synced_at); $this->assertSame(0,$old->groups()->count());
    }
}
